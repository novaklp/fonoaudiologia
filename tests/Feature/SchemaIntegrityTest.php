<?php

namespace Tests\Feature;

use App\Models\AuditoriaLog;
use App\Models\Clinica;
use App\Models\ComisionDetalle;
use App\Models\Factura;
use App\Models\LiquidacionClinica;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Services\AuditService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchemaIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $clinic = Clinica::create(['cli_nombre' => 'Sede ficticia', 'cli_porcentaje_comision' => '25.50', 'cli_es_propio' => false]);
        $os = ObraSocial::create(['os_nombre' => 'Cobertura ficticia', 'os_requiere_recibo' => false, 'os_porcentaje_facturacion' => '80.00']);
        $patient = Paciente::create(['pac_codigo' => 'TEST-001', 'pac_nombre_completo' => 'Paciente ficticio', 'pac_dni' => '12345678', 'pac_cli_id' => $clinic->getKey(), 'pac_os_id' => $os->getKey(), 'pac_estado' => 'activo']);
        $invoice = ['fac_pac_id' => $patient->getKey(), 'fac_cli_id' => $clinic->getKey(), 'fac_os_id' => $os->getKey(), 'fac_tipo' => 'FC', 'fac_punto_venta' => '00001', 'fac_numero' => '00000001', 'fac_fecha_emision' => '2026-11-19', 'fac_periodo' => '2026-11', 'fac_sesiones' => 1, 'fac_valor_unitario' => '12345.67', 'fac_importe_bruto' => '12345.67', 'fac_porcentaje_aplicado' => '80.00', 'fac_es_institucional' => false, 'fac_estado' => 'emitida'];
        $bill = Factura::create($invoice);
        $liquidation = LiquidacionClinica::create(['liq_cli_id' => $clinic->getKey(), 'liq_fecha_rendicion' => '2026-11-19', 'liq_monto_entregado' => '100.00', 'liq_ioma_incluido' => '0.00', 'liq_particulares_incluido' => '0.00']);

        return [$clinic, $patient, $invoice, $bill, $liquidation];
    }

    public function test_monetary_casts_preserve_exact_decimal_strings(): void
    {
        [$clinic,,,$bill] = $this->fixture();
        $this->assertSame('25.50', $clinic->fresh()->cli_porcentaje_comision);
        $this->assertSame('12345.67', $bill->fresh()->fac_importe_bruto);
        $this->assertSame('80.00', $bill->fresh()->fac_porcentaje_aplicado);
    }

    public function test_same_invoice_number_is_allowed_for_a_different_point_of_sale(): void
    {
        [,,$invoice] = $this->fixture();
        $invoice['fac_punto_venta'] = '00002';
        Factura::create($invoice);
        $this->assertDatabaseCount('facturas', 2);
    }

    public function test_identical_invoice_number_type_and_point_of_sale_are_unique(): void
    {
        [,,$invoice] = $this->fixture();
        $this->expectException(QueryException::class);
        Factura::create($invoice);
    }

    public function test_normal_commission_cannot_repeat_patient_period_on_another_invoice(): void
    {
        [, $patient,$invoice,$bill,$liquidation] = $this->fixture();
        $detail = ['com_liq_id' => $liquidation->getKey(), 'com_fac_id' => $bill->getKey(), 'com_pac_id' => $patient->getKey(), 'com_periodo' => '2026-11', 'com_monto_esperado' => '100.00', 'com_monto_pagado' => '100.00', 'com_tipo' => 'normal'];
        ComisionDetalle::create($detail);
        $invoice['fac_numero'] = '00000002';
        $other = Factura::create($invoice);
        $detail['com_fac_id'] = $other->getKey();
        $this->expectException(QueryException::class);
        ComisionDetalle::create($detail);
    }

    public function test_advance_does_not_consume_the_normal_commission_unique_slot(): void
    {
        [, $patient,,$bill,$liquidation] = $this->fixture();
        $detail = ['com_liq_id' => $liquidation->getKey(), 'com_fac_id' => $bill->getKey(), 'com_pac_id' => $patient->getKey(), 'com_periodo' => '2026-11', 'com_monto_esperado' => '100.00', 'com_monto_pagado' => '100.00', 'com_tipo' => 'anticipada'];
        ComisionDetalle::create($detail);
        $detail['com_tipo'] = 'normal';
        ComisionDetalle::create($detail);
        $this->assertDatabaseCount('comisiones_detalle', 2);
    }

    public function test_referenced_clinic_cannot_be_deleted(): void
    {
        [$clinic] = $this->fixture();
        $this->expectException(QueryException::class);
        $clinic->delete();
    }

    public function test_audit_entries_cannot_be_deleted_with_query_builder(): void
    {
        [$clinic] = $this->fixture();
        app(AuditService::class)->record($clinic, 'alta');
        $this->expectException(QueryException::class);
        AuditoriaLog::query()->delete();
    }

    public function test_first_admin_setup_is_restricted_to_loopback(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '192.168.1.20'])->get('/configuracion-inicial')->assertForbidden();
    }
}
