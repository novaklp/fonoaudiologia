<?php

namespace Tests\Feature;

use App\Livewire\PatientDirectory;
use App\Models\AuditoriaLog;
use App\Models\Autorizacion;
use App\Models\Clinica;
use App\Models\Factura;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\Usuario;
use App\Services\AuditService;
use App\Services\PatientService;
use App\Services\ScheduleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class PatientTest extends TestCase
{
    use RefreshDatabase;

    private function actor(string $role = 'admin'): Usuario
    {
        $user = Usuario::create(['usu_nombre' => 'Usuario de prueba', 'usu_email' => $role.'@example.test', 'usu_password' => 'ClaveDePrueba123!', 'usu_rol' => $role, 'usu_activo' => true]);
        $this->actingAs($user);

        return $user;
    }

    private function data(): array
    {
        $clinic = Clinica::create(['cli_nombre' => 'Sede de prueba', 'cli_porcentaje_comision' => '25.00', 'cli_es_propio' => false]);
        $coverage = ObraSocial::create(['os_nombre' => 'Cobertura de prueba', 'os_requiere_recibo' => false, 'os_porcentaje_facturacion' => '80.00']);

        return ['name' => 'Paciente de prueba', 'dni' => '12.345.678', 'affiliate' => 'AF-001', 'clinic_id' => (string) $clinic->getKey(), 'coverage_id' => (string) $coverage->getKey(), 'sessions' => '8', 'status' => 'activo', 'status_note' => '', 'discharged_on' => ''];
    }

    private function createPatient(array $data): Paciente
    {
        return app(PatientService::class)->save(null, $data);
    }

    public function test_guest_cannot_access_patient_route(): void
    {
        $this->get('/pacientes')->assertRedirect('/ingresar');
    }

    public function test_creation_assigns_code_normalizes_dni_and_audits_once(): void
    {
        $this->actor();
        $data = $this->data();
        Livewire::test(PatientDirectory::class)->call('create')->set('form', $data)->call('save')->assertHasNoErrors();
        $patient = Paciente::firstOrFail();
        $this->assertSame(sprintf('PAC-%03d', $patient->getKey()), $patient->pac_codigo);
        $this->assertSame('12345678', $patient->pac_dni);
        $this->assertSame('AF-001', $patient->pac_numero_afiliado);
        $this->assertDatabaseCount('auditoria_logs', 1);
        $audit = AuditoriaLog::first();
        $this->assertSame('pacientes', $audit->aud_entidad);
        $this->assertSame('alta', $audit->aud_accion);
        $this->assertSame($patient->pac_codigo, $audit->aud_valores_nuevos['pac_codigo']);
    }

    public function test_codes_are_server_assigned_and_never_changed_on_edit(): void
    {
        $this->actor();
        $data = $this->data();
        $first = $this->createPatient($data);
        $data['dni'] = '87654321';
        $second = $this->createPatient($data);
        $this->assertSame(sprintf('PAC-%03d', $second->getKey()), $second->pac_codigo);
        $data['name'] = 'Nombre actualizado';
        $data['pac_codigo'] = 'HACK';
        $updated = app(PatientService::class)->save($second->getKey(), $data, PatientService::version($second));
        $this->assertSame(sprintf('PAC-%03d', $second->getKey()), $updated->pac_codigo);
        $this->assertSame(sprintf('PAC-%03d', $first->getKey()), $first->fresh()->pac_codigo);
    }

    public function test_invalid_foreign_relations_do_not_create_patient_or_audit(): void
    {
        $this->actor();
        $data = $this->data();
        $data['coverage_id'] = '999999';
        Livewire::test(PatientDirectory::class)->call('create')->set('form', $data)->call('save')->assertHasErrors('form.coverage_id');
        $this->assertDatabaseCount('pacientes', 0);
        $this->assertDatabaseCount('auditoria_logs', 0);
    }

    public function test_invalid_dni_and_zero_or_negative_sessions_are_rejected(): void
    {
        $this->actor();
        $data = $this->data();
        foreach (['ABC123', '123456', '1234567890'] as $badDni) {
            $data['dni'] = $badDni;
            $data['sessions'] = '0';
            Livewire::test(PatientDirectory::class)->call('create')->set('form', $data)->call('save')
                ->assertHasErrors(['form.dni', 'form.sessions'])
                ->assertSee('Las sesiones autorizadas deben ser al menos 1');
        }
        $this->assertDatabaseCount('pacientes', 0);

        // 7-digit and 9-digit DNIs are accepted cleanly.
        $seven = $data;
        $seven['dni'] = '1234567';
        $seven['sessions'] = '';
        Livewire::test(PatientDirectory::class)->call('create')->set('form', $seven)->call('save')->assertHasNoErrors();

        $nine = $data;
        $nine['dni'] = '123456789';
        $nine['sessions'] = '4';
        Livewire::test(PatientDirectory::class)->call('create')->set('form', $nine)->call('save')->assertHasNoErrors();
        $this->assertDatabaseCount('pacientes', 2);
    }

    public function test_same_dni_uses_one_patient_record(): void
    {
        $this->actor();
        $data = $this->data();
        $this->createPatient($data);
        Livewire::test(PatientDirectory::class)->call('create')->set('form', $data)->call('save')->assertHasErrors('form.dni');
        $this->assertDatabaseCount('pacientes', 1);
    }

    public function test_professional_can_read_but_cannot_write_patients(): void
    {
        $this->actor();
        $data = $this->data();
        $patient = $this->createPatient($data);
        $this->actor('profesional');
        $this->get('/pacientes')->assertOk()->assertSee('Paciente de prueba')->assertDontSee('＋ Agregar paciente');
        Livewire::test(PatientDirectory::class)->call('show', $patient->getKey())->assertSee('AF-001');
        Livewire::test(PatientDirectory::class)->call('create')->assertForbidden();
        Livewire::test(PatientDirectory::class)->call('edit', $patient->getKey())->assertForbidden();
        Livewire::test(PatientDirectory::class)->set('form', $data)->call('save')->assertForbidden();
        $this->assertDatabaseCount('pacientes', 1);
    }

    public function test_baja_requires_reason_and_date_and_keeps_history(): void
    {
        $this->actor();
        $data = $this->data();
        $patient = $this->createPatient($data);
        Livewire::test(PatientDirectory::class)->call('edit', $patient->getKey())->set('form.status', 'baja')->call('save')->assertHasErrors(['form.status_note', 'form.discharged_on']);
        Livewire::test(PatientDirectory::class)->call('edit', $patient->getKey())->set('form.status', 'baja')->set('form.status_note', 'Finalizó la atención')->set('form.discharged_on', now(config('consultorio.timezone'))->toDateString())->call('save')->assertHasNoErrors();
        $this->assertSame('baja', $patient->fresh()->pac_estado);
        $this->assertDatabaseHas('auditoria_logs', ['aud_entidad' => 'pacientes', 'aud_accion' => 'baja']);
        $this->assertDatabaseCount('pacientes', 1);
    }

    public function test_reactivation_preserves_previous_note_in_audit(): void
    {
        $this->actor();
        $data = $this->data();
        $data['status'] = 'baja';
        $data['status_note'] = 'Motivo de prueba';
        $data['discharged_on'] = now(config('consultorio.timezone'))->toDateString();
        $patient = $this->createPatient($data);
        Livewire::test(PatientDirectory::class)->call('edit', $patient->getKey())->set('form.status', 'activo')->call('save')->assertHasNoErrors();
        $this->assertSame('activo', $patient->fresh()->pac_estado);
        $this->assertNull($patient->fresh()->pac_fecha_baja);
        $audit = AuditoriaLog::where('aud_accion', 'reactivacion')->firstOrFail();
        $this->assertSame('Motivo de prueba', $audit->aud_valores_anteriores['pac_nota_estado']);
    }

    public function test_concurrent_edit_cannot_overwrite_more_recent_change(): void
    {
        $this->actor();
        $data = $this->data();
        $patient = $this->createPatient($data);
        $component = Livewire::test(PatientDirectory::class)->call('edit', $patient->getKey());
        $patient->update(['pac_nombre_completo' => 'Cambio reciente de otra sesión']);
        $component->set('form.name', 'Cambio desactualizado')->call('save')->assertHasErrors('form.record');
        $this->assertSame('Cambio reciente de otra sesión', $patient->fresh()->pac_nombre_completo);
        $this->assertDatabaseCount('auditoria_logs', 1);
    }

    public function test_patient_filters_search_normalized_dni_and_status(): void
    {
        $this->actor();
        $data = $this->data();
        $this->createPatient($data);
        $other = $data;
        $other['name'] = 'Segunda persona';
        $other['dni'] = '87654321';
        $other['status'] = 'baja';
        $other['status_note'] = 'Motivo';
        $other['discharged_on'] = now(config('consultorio.timezone'))->toDateString();
        $this->createPatient($other);
        Livewire::test(PatientDirectory::class)->set('search', '12.345.678')->assertSee('Paciente de prueba')->assertDontSee('Segunda persona');
        Livewire::test(PatientDirectory::class)->set('status', 'baja')->assertSee('Segunda persona')->assertDontSee('Paciente de prueba');
        Livewire::test(PatientDirectory::class)->set('search', 'No existe')->assertSee('No encontramos coincidencias')->call('clearFilters')->assertSee('Segunda persona');
    }

    public function test_reassignment_does_not_rewrite_historic_invoices_or_authorizations(): void
    {
        $this->actor();
        $data = $this->data();
        $patient = $this->createPatient($data);
        $invoice = Factura::create(['fac_pac_id' => $patient->getKey(), 'fac_cli_id' => $data['clinic_id'], 'fac_os_id' => $data['coverage_id'], 'fac_tipo' => 'FC', 'fac_punto_venta' => '00001', 'fac_numero' => '00000001', 'fac_fecha_emision' => '2026-11-19', 'fac_periodo' => '2026-11', 'fac_sesiones' => 1, 'fac_valor_unitario' => '100.00', 'fac_importe_bruto' => '100.00', 'fac_porcentaje_aplicado' => '80.00', 'fac_es_institucional' => false, 'fac_estado' => 'emitida']);
        $authorization = Autorizacion::create(['aut_pac_id' => $patient->getKey(), 'aut_os_id' => $data['coverage_id'], 'aut_estado' => 'pendiente_validacion']);
        $newClinic = Clinica::create(['cli_nombre' => 'Nueva sede', 'cli_porcentaje_comision' => '30', 'cli_es_propio' => false]);
        $newCoverage = ObraSocial::create(['os_nombre' => 'Nueva cobertura', 'os_requiere_recibo' => false, 'os_porcentaje_facturacion' => '100']);
        $oldClinic = $data['clinic_id'];
        $oldCoverage = $data['coverage_id'];
        $data['clinic_id'] = (string) $newClinic->getKey();
        $data['coverage_id'] = (string) $newCoverage->getKey();
        app(PatientService::class)->save($patient->getKey(), $data, PatientService::version($patient));
        $this->assertSame((int) $oldClinic, $invoice->fresh()->fac_cli_id);
        $this->assertSame((int) $oldCoverage, $invoice->fresh()->fac_os_id);
        $this->assertSame((int) $oldCoverage, $authorization->fresh()->aut_os_id);
        $this->assertSame($newClinic->getKey(), $patient->fresh()->pac_cli_id);
    }

    public function test_audit_failure_rolls_back_patient_mutation(): void
    {
        $this->actor();
        $data = $this->data();
        $this->mock(AuditService::class)->shouldReceive('record')->once()->andThrow(new \RuntimeException('Fallo simulado de auditoría'));
        try {
            $this->createPatient($data);
            $this->fail('Debe propagarse el fallo');
        } catch (\RuntimeException $error) {
            $this->assertSame('Fallo simulado de auditoría', $error->getMessage());
        }$this->assertDatabaseCount('pacientes', 0);
    }

    public function test_delete_is_not_an_authorized_operation(): void
    {
        $user = $this->actor();
        $patient = $this->createPatient($this->data());
        $this->assertFalse(Gate::forUser($user)->allows('delete', $patient));
        $this->delete('/pacientes/'.$patient->getKey())->assertNotFound();
        $this->assertDatabaseCount('pacientes', 1);
    }

    public function test_editing_identifier_is_locked_against_client_tampering(): void
    {
        $this->actor();
        $patient = $this->createPatient($this->data());
        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test(PatientDirectory::class)->call('edit', $patient->getKey())->set('editing', 999);
    }

    public function test_punctuation_search_does_not_match_every_dni(): void
    {
        $this->actor();
        $this->createPatient($this->data());
        Livewire::test(PatientDirectory::class)->set('search', '...')->assertSee('No encontramos coincidencias')->assertDontSee('Paciente de prueba');
    }

    public function test_discharge_date_uses_buenos_aires_calendar(): void
    {
        $this->travelTo(Carbon::parse('2026-11-20 01:00:00', 'UTC'));
        $this->actor();
        $data = $this->data();
        $data['status'] = 'baja';
        $data['status_note'] = 'Motivo';
        $data['discharged_on'] = '2026-11-20';
        Livewire::test(PatientDirectory::class)->call('create')->set('form', $data)->call('save')->assertHasErrors('form.discharged_on');
        $this->travelBack();
    }

    public function test_baja_automatically_cancels_active_schedules_and_releases_slot(): void
    {
        $this->actor();
        $base = $this->data();
        $first = $this->createPatient($base);
        $otherData = $base;
        $otherData['dni'] = '87654321';
        $otherData['name'] = 'Segundo paciente';
        $second = $this->createPatient($otherData);

        $schedule = app(ScheduleService::class)->save($first->pac_id, null, [
            'day' => '1',
            'start' => '09:00',
            'duration' => '45',
            'from' => '2026-11-02',
            'to' => '2026-12-28',
            'clinic_id' => $first->pac_cli_id,
            'status' => 'activo',
        ]);

        Livewire::test(PatientDirectory::class)
            ->call('edit', $first->pac_id)
            ->set('form.status', 'baja')
            ->assertSee('cancelarán automáticamente 1 horario(s) activo(s)')
            ->set('form.status_note', 'Egreso terapéutico')
            ->set('form.discharged_on', now(config('consultorio.timezone'))->toDateString())
            ->call('save')
            ->assertHasNoErrors();

        $schedule->refresh();
        $this->assertSame('cancelado', $schedule->hor_estado);
        $this->assertStringContainsString('Egreso terapéutico', (string) $schedule->hor_motivo);
        $this->assertDatabaseHas('auditoria_logs', [
            'aud_entidad' => 'horarios_paciente',
            'aud_entidad_id' => $schedule->hor_id,
            'aud_accion' => 'cancelacion',
        ]);

        // Released slot can now be assigned to another patient without overlap error.
        app(ScheduleService::class)->save($second->pac_id, null, [
            'day' => '1',
            'start' => '09:00',
            'duration' => '45',
            'from' => '2026-11-02',
            'to' => '2026-12-28',
            'clinic_id' => $second->pac_cli_id,
            'status' => 'activo',
        ]);
    }
}
