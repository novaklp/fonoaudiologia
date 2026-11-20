<?php

namespace Tests\Feature;

use App\Livewire\Catalog;
use App\Livewire\CollectionDirectory;
use App\Livewire\ReceiptDirectory;
use App\Models\AuditoriaLog;
use App\Models\Clinica;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\ReciboCobro;
use App\Models\Usuario;
use App\Services\CatalogService;
use App\Services\CollectionService;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ReceiptDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(array $extra = []): ObraSocial
    {
        $this->actingAs(Usuario::create(['usu_nombre' => 'Entrega QA', 'usu_email' => 'entrega@example.test', 'usu_password' => 'SoloQA123456!', 'usu_rol' => 'admin', 'usu_activo' => true]));

        return app(CatalogService::class)->save('obras-sociales', null, array_replace(['nombre' => 'Cobertura entrega QA', 'requiere_recibo' => true, 'plazo_recibo_horas' => 48, 'porcentaje_facturacion' => '100', 'recibo_canal' => 'portal', 'recibo_destino' => 'https://portal.example.test/recibos', 'recibo_instrucciones' => 'Subir archivo Word con el detalle cobrado.'], $extra));
    }

    private function bank(ObraSocial $os)
    {
        return app(CollectionService::class)->register(['coverage_id' => $os->os_id, 'bank' => 'Banco QA', 'accredited_at' => '2026-01-23T14:30', 'op' => 'ENTREGA-QA', 'gross' => '100', 'withheld' => '0', 'net' => '100'], (string) Str::uuid());
    }

    public function test_delivery_configuration_snapshot_survives_catalog_changes_and_is_visible_in_task(): void
    {
        $os = $this->fixture();
        $bank = $this->bank($os);
        $clinic = Clinica::create(['cli_nombre' => 'Sede entrega QA', 'cli_porcentaje_comision' => '25', 'cli_es_propio' => false]);
        $p = Paciente::create(['pac_codigo' => 'ENT-QA', 'pac_nombre_completo' => 'Paciente entrega QA', 'pac_dni' => '96000001', 'pac_cli_id' => $clinic->cli_id, 'pac_os_id' => $os->os_id, 'pac_estado' => 'activo']);
        $f = app(InvoiceService::class)->register(['institutional' => false, 'patient_id' => $p->pac_id, 'clinic_id' => $clinic->cli_id, 'coverage_id' => $os->os_id, 'point' => '1', 'number' => '1', 'issued_on' => '2026-01-20', 'period' => '2026-01', 'sessions' => '1', 'unit_value' => '100', 'amount' => '100', 'percentage' => '100', 'description' => 'Prestaciones QA'], (string) Str::uuid());
        app(CatalogService::class)->save('obras-sociales', $os->os_id, ['nombre' => $os->os_nombre, 'requiere_recibo' => true, 'plazo_recibo_horas' => 24, 'porcentaje_facturacion' => '100', 'recibo_canal' => 'email', 'recibo_destino' => 'recibos@example.test', 'recibo_instrucciones' => 'Enviar documento por email.']);
        app(CollectionService::class)->allocate($bank->cob_id, [['invoice_id' => $f->fac_id]], (string) Str::uuid());
        $task = ReciboCobro::firstOrFail();
        $this->assertSame('portal', $bank->fresh()->cob_contexto['recibo_canal']);
        Livewire::test(ReceiptDirectory::class)->call('show', $task->rec_id)->assertSee('Portal de la obra social')->assertSee('https://portal.example.test/recibos')->assertSee('Subir archivo Word')->assertDontSee('recibos@example.test');
        Livewire::test(CollectionDirectory::class)->call('show', $bank->cob_id)->assertSee('https://portal.example.test/recibos');
        $next = $this->bank($os->fresh());
        $this->assertSame('email', $next->cob_contexto['recibo_canal']);
        $this->assertSame('recibos@example.test', $next->cob_contexto['recibo_destino']);
    }

    public function test_invalid_channel_or_destination_is_rejected_in_service_without_writes(): void
    {
        $os = $this->fixture();
        $count = AuditoriaLog::count();
        foreach ([['recibo_canal' => 'sms', 'recibo_destino' => ''], ['recibo_canal' => 'email', 'recibo_destino' => 'https://portal.example.test'], ['recibo_canal' => 'portal', 'recibo_destino' => 'recibos@example.test'], ['recibo_canal' => 'portal', 'recibo_destino' => 'javascript:alert(1)'], ['recibo_canal' => '', 'recibo_destino' => 'recibos@example.test']] as $extra) {
            try {
                app(CatalogService::class)->save('obras-sociales', $os->os_id, array_replace(['nombre' => $os->os_nombre, 'requiere_recibo' => true, 'plazo_recibo_horas' => 48], $extra));
                $this->fail('Debe rechazar');
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
            $this->assertSame('portal', $os->fresh()->os_recibo_canal);
            $this->assertSame($count, AuditoriaLog::count());
        }
    }

    public function test_unrequired_receipt_does_not_claim_delivery_requirement(): void
    {
        $os = $this->fixture(['requiere_recibo' => false]);
        $bank = $this->bank($os);
        Livewire::test(CollectionDirectory::class)->call('show', $bank->cob_id)->assertSee('La cobertura no exigía recibo')->assertDontSee('Instrucciones conservadas:');
        $this->assertSame(0, ReciboCobro::count());
    }

    public function test_legacy_without_delivery_snapshot_does_not_fall_back_to_catalog(): void
    {
        $os = $this->fixture(['recibo_canal' => null, 'recibo_destino' => null, 'recibo_instrucciones' => null]);
        $bank = $this->bank($os);
        $context = $bank->cob_contexto;
        unset($context['recibo_canal'],$context['recibo_destino'],$context['recibo_instrucciones']);
        $bank->update(['cob_contexto' => $context]);
        Livewire::test(CollectionDirectory::class)->call('show', $bank->cob_id)->assertSee('Sin canal histórico registrado')->assertDontSee('https://portal.example.test/recibos');
    }

    public function test_catalog_form_saves_delivery_and_professional_cannot_configure(): void
    {
        $os = $this->fixture();
        Livewire::test(Catalog::class, ['kind' => 'obras-sociales'])->call('edit', $os->os_id)->assertSee('Canal de entrega del recibo')->set('form.recibo_canal', 'email')->set('form.recibo_destino', 'recibos@example.test')->call('save')->assertHasNoErrors();
        $this->assertSame('email', $os->fresh()->os_recibo_canal);
        auth()->user()->update(['usu_rol' => 'profesional']);
        Livewire::test(Catalog::class, ['kind' => 'obras-sociales'])->assertForbidden();
    }
}
