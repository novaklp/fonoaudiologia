<?php

namespace Tests\Feature;

use App\Livewire\PatientAuthorizations;
use App\Livewire\PatientDirectory;
use App\Models\AuditoriaLog;
use App\Models\Autorizacion;
use App\Models\Clinica;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\Usuario;
use App\Services\AuditService;
use App\Services\AuthorizationService;
use App\Services\HistoryPresenter;
use App\Services\PatientService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $user = Usuario::create(['usu_nombre' => 'Administración QA', 'usu_email' => 'authorization@example.test', 'usu_password' => 'PruebaSegura123!', 'usu_rol' => 'admin', 'usu_activo' => true]);
        $this->actingAs($user);
        $clinic = Clinica::create(['cli_nombre' => 'Sede QA', 'cli_porcentaje_comision' => '25', 'cli_es_propio' => false]);
        $coverage = ObraSocial::create(['os_nombre' => 'Cobertura original QA', 'os_requiere_recibo' => false, 'os_porcentaje_facturacion' => '100.00']);
        $patientData = ['name' => 'Paciente autorizaciones QA', 'dni' => '12345678', 'affiliate' => 'AF-001', 'clinic_id' => $clinic->cli_id, 'coverage_id' => $coverage->os_id, 'sessions' => 8, 'status' => 'activo', 'status_note' => '', 'discharged_on' => ''];
        $patient = app(PatientService::class)->save(null, $patientData);
        $data = ['number' => 'AUT-QA-2026', 'coverage_id' => $coverage->os_id, 'from' => '2026-01-01', 'to' => '2026-12-31', 'service' => 'Fonoaudiología', 'sessions' => 8, 'unit' => 'mes', 'conditions' => 'Según autorización de prueba', 'affiliate' => 'AF-001', 'confirm' => true, 'reason' => ''];

        return [$user, $patient, $coverage, $data, $patientData];
    }

    private function create(Paciente $patient, array $data): Autorizacion
    {
        return app(AuthorizationService::class)->save($patient->pac_id, null, $data);
    }

    public function test_guest_is_redirected_from_authorizations(): void
    {
        $this->get('/pacientes/1/autorizaciones')->assertRedirect('/ingresar');
    }

    public function test_dni_unique_is_enforced_by_database_even_if_service_is_bypassed(): void
    {
        [, $patient] = $this->fixture();
        $other = $patient->replicate();
        $other->pac_codigo = 'OTRO';
        $this->expectException(QueryException::class);
        $other->save();
    }

    public function test_coverage_change_does_not_allow_second_patient_with_same_dni(): void
    {
        [, $patient,,$data,$patientData] = $this->fixture();
        $other = ObraSocial::create(['os_nombre' => 'Otra QA', 'os_requiere_recibo' => false, 'os_porcentaje_facturacion' => '80']);
        $patientData['coverage_id'] = $other->os_id;
        Livewire::test(PatientDirectory::class)->call('create')->set('form', $patientData)->call('save')->assertHasErrors('form.dni');
        $this->assertDatabaseCount('pacientes', 1);
    }

    public function test_incomplete_authorization_can_be_saved_pending(): void
    {
        [, $patient,$coverage] = $this->fixture();
        $row = $this->create($patient, ['coverage_id' => $coverage->os_id, 'confirm' => false]);
        $this->assertSame('pendiente_validacion', $row->aut_estado);
        $this->assertNull($row->aut_vigente_hasta);
        $this->assertNull($row->aut_datos_confirmados);
        $this->assertNull($row->aut_validada_por_id);
        $this->assertDatabaseHas('auditoria_logs', ['aud_entidad' => 'autorizaciones', 'aud_entidad_id' => $row->aut_id, 'aud_accion' => 'alta']);
    }

    public function test_validation_requires_dates_service_and_human_confirmation(): void
    {
        [, $patient] = $this->fixture();
        Livewire::test(PatientAuthorizations::class, ['patientId' => $patient->pac_id])->call('create')->set('form.confirm', true)->call('save')->assertHasErrors(['form.from', 'form.to', 'form.service']);
        $this->assertDatabaseCount('autorizaciones', 0);
    }

    public function test_validated_authorization_keeps_patient_and_coverage_snapshot(): void
    {
        [$user,$patient,$coverage,$data] = $this->fixture();
        $row = $this->create($patient, $data);
        $this->assertSame('validada', $row->aut_estado);
        $this->assertSame($user->usu_id, $row->aut_validada_por_id);
        $this->assertSame('12345678', $row->aut_datos_confirmados['paciente']['dni']);
        $this->assertSame($coverage->os_nombre, $row->aut_datos_confirmados['obra_social']['nombre']);
        $this->assertSame('mes', $row->aut_datos_confirmados['unidad']);
        $this->assertDatabaseHas('auditoria_logs', ['aud_entidad' => 'autorizaciones', 'aud_accion' => 'alta_validada']);
    }

    public function test_reversed_validity_dates_are_rejected(): void
    {
        [, $patient,,$data] = $this->fixture();
        $data['to'] = '2025-12-31';
        Livewire::test(PatientAuthorizations::class, ['patientId' => $patient->pac_id])->call('create')->set('form', $data)->call('save')->assertHasErrors('form.to');
        $this->assertDatabaseCount('autorizaciones', 0);
    }

    public function test_sessions_never_have_an_implicit_unit(): void
    {
        [, $patient,,$data] = $this->fixture();
        $data['unit'] = '';
        Livewire::test(PatientAuthorizations::class, ['patientId' => $patient->pac_id])->call('create')->set('form', $data)->call('save')->assertHasErrors('form.unit');
    }

    public function test_one_authorization_covers_multiple_periods_without_duplication(): void
    {
        [, $patient,,$data] = $this->fixture();
        $this->create($patient, $data);
        foreach (['2026-01', '2026-06', '2026-12'] as $period) {
            Livewire::test(PatientAuthorizations::class, ['patientId' => $patient->pac_id])->set('period', $period)->assertSee('AUT-QA-2026');
        }
        Livewire::test(PatientAuthorizations::class, ['patientId' => $patient->pac_id])->set('period', '2027-01')->assertDontSee('AUT-QA-2026');
        $this->assertDatabaseCount('autorizaciones', 1);
    }

    public function test_renewal_creates_another_record_and_does_not_mutate_original(): void
    {
        [, $patient,,$data] = $this->fixture();
        $original = $this->create($patient, $data);
        $originalData = $original->getRawOriginal();
        $data['number'] = 'AUT-QA-2027';
        $data['from'] = '2027-01-01';
        $data['to'] = '2027-12-31';
        $renewed = app(AuthorizationService::class)->save($patient->pac_id, null, $data, null, $original->aut_id);
        $this->assertSame($original->aut_id, $renewed->aut_renueva_id);
        $this->assertEquals($originalData, $original->fresh()->getRawOriginal());
        $this->assertDatabaseCount('pacientes', 1);
        $this->assertDatabaseCount('autorizaciones', 2);
        $this->assertDatabaseHas('auditoria_logs', ['aud_entidad' => 'autorizaciones', 'aud_entidad_id' => $renewed->aut_id, 'aud_accion' => 'renovacion_validada']);
    }

    public function test_changed_patient_coverage_preserves_old_authorization_and_audit_labels(): void
    {
        [, $patient,$coverage,$data,$patientData] = $this->fixture();
        $old = $this->create($patient, $data);
        $new = ObraSocial::create(['os_nombre' => 'Nueva cobertura QA', 'os_requiere_recibo' => false, 'os_porcentaje_facturacion' => '80']);
        $patientData['coverage_id'] = $new->os_id;
        $patientData['affiliate'] = 'AF-NUEVO';
        $patient = app(PatientService::class)->save($patient->pac_id, $patientData, PatientService::version($patient));
        $this->assertSame($coverage->os_id, $old->fresh()->aut_os_id);
        $this->assertSame($coverage->os_nombre, $old->fresh()->aut_datos_confirmados['obra_social']['nombre']);
        $audit = AuditoriaLog::where('aud_entidad', 'pacientes')->where('aud_accion', 'edicion')->firstOrFail();
        $this->assertSame('Cobertura original QA', $audit->aud_valores_anteriores['_contexto']['obra_social']);
        $this->assertSame('Nueva cobertura QA', $audit->aud_valores_nuevos['_contexto']['obra_social']);
        $component = Livewire::test(PatientAuthorizations::class, ['patientId' => $patient->pac_id])->call('renew', $old->aut_id);
        $component->assertSet('form.coverage_id', (string) $new->os_id)->assertSet('form.from', '')->assertSet('form.confirm', false);
        $coverage->update(['os_nombre' => 'Nombre actual cambiado']);
        $this->assertSame('Cobertura original QA', $old->fresh()->aut_datos_confirmados['obra_social']['nombre']);
        $this->assertDatabaseCount('pacientes', 1);
    }

    public function test_validated_correction_requires_reason_and_preserves_previous_version(): void
    {
        [, $patient,,$data] = $this->fixture();
        $original = $this->create($patient, $data);
        $component = Livewire::test(PatientAuthorizations::class, ['patientId' => $patient->pac_id])->call('edit', $original->aut_id)->set('form.conditions', 'Corrección de condiciones');
        $component->call('save')->assertHasErrors('form.reason');
        $component->set('form.reason', 'Se corrigió la transcripción')->call('save')->assertHasNoErrors();
        $this->assertSame('pendiente_validacion', $original->fresh()->aut_estado);
        $this->assertNull($original->fresh()->aut_validada_at);
        $audit = AuditoriaLog::where('aud_entidad', 'autorizaciones')->where('aud_accion', 'correccion')->firstOrFail();
        $old = $audit->aud_valores_anteriores['aut_datos_confirmados'];
        $old = is_string($old) ? json_decode($old, true) : $old;
        $this->assertSame('Según autorización de prueba', $old['condiciones']);
        $this->assertSame('Corrección de condiciones', $original->fresh()->aut_datos_cargados['condiciones']);
    }

    public function test_authorization_cannot_be_overwritten_from_stale_form(): void
    {
        [, $patient,,$data] = $this->fixture();
        $row = $this->create($patient, $data);
        $component = Livewire::test(PatientAuthorizations::class, ['patientId' => $patient->pac_id])->call('edit', $row->aut_id);
        $row->update(['aut_numero' => 'Cambiada en otra sesión']);
        $component->set('form.reason', 'Corrección')->call('save')->assertHasErrors('form.record');
        $this->assertSame('Cambiada en otra sesión', $row->fresh()->aut_numero);
    }

    public function test_authorization_ids_are_scoped_to_the_route_patient(): void
    {
        [, $patient,,$data,$patientData] = $this->fixture();
        $row = $this->create($patient, $data);
        $patientData['dni'] = '87654321';
        $other = app(PatientService::class)->save(null, $patientData);
        Livewire::test(PatientAuthorizations::class, ['patientId' => $other->pac_id])->call('show', $row->aut_id)->assertNotFound();
        Livewire::test(PatientAuthorizations::class, ['patientId' => $other->pac_id])->call('renew', $row->aut_id)->assertNotFound();
    }

    public function test_professional_can_consult_history_but_cannot_create_or_renew(): void
    {
        [, $patient,,$data] = $this->fixture();
        $row = $this->create($patient, $data);
        $professional = Usuario::create(['usu_nombre' => 'Profesional QA', 'usu_email' => 'prof@example.test', 'usu_password' => 'PruebaSegura123!', 'usu_rol' => 'profesional', 'usu_activo' => true]);
        $this->actingAs($professional);
        $this->get('/pacientes/'.$patient->pac_id.'/autorizaciones')->assertOk()->assertDontSee('＋ Agregar autorización');
        Livewire::test(PatientAuthorizations::class, ['patientId' => $patient->pac_id])->call('show', $row->aut_id)->assertSee('Historial de cambios');
        Livewire::test(PatientAuthorizations::class, ['patientId' => $patient->pac_id])->call('create')->assertForbidden();
        Livewire::test(PatientAuthorizations::class, ['patientId' => $patient->pac_id])->call('renew', $row->aut_id)->assertForbidden();
        Livewire::test(PatientAuthorizations::class, ['patientId' => $patient->pac_id])->call('edit', $row->aut_id)->assertForbidden();
    }

    public function test_authorization_and_audit_are_atomic(): void
    {
        [, $patient,,$data] = $this->fixture();
        $this->mock(AuditService::class)->shouldReceive('record')->once()->andThrow(new \RuntimeException('Fallo de auditoría QA'));
        try {
            $this->create($patient, $data);
            $this->fail('Debe fallar');
        } catch (\RuntimeException $error) {
            $this->assertSame('Fallo de auditoría QA', $error->getMessage());
        }
        $this->assertDatabaseCount('autorizaciones', 0);
        $this->assertDatabaseCount('pacientes', 1);
    }

    public function test_history_presenter_uses_old_snapshot_even_after_catalog_rename(): void
    {
        [, $patient,$coverage,$data] = $this->fixture();
        $row = $this->create($patient, $data);
        $audit = AuditoriaLog::where('aud_entidad', 'autorizaciones')->firstOrFail();
        $coverage->update(['os_nombre' => 'Nombre posterior']);
        $changes = app(HistoryPresenter::class)->changes($audit);
        $coverageChange = collect($changes)->firstWhere('label', 'Obra social');
        $this->assertSame('Cobertura original QA', $coverageChange['after']);
        Livewire::test(PatientAuthorizations::class, ['patientId' => $patient->pac_id])->call('show', $row->aut_id)->assertSee('Cobertura original QA');
    }

    public function test_pending_authorization_audit_keeps_coverage_name_after_catalog_rename(): void
    {
        [, $patient, $coverage, $data] = $this->fixture();
        $data['confirm'] = false;
        $this->create($patient, $data);
        $audit = AuditoriaLog::where('aud_entidad', 'autorizaciones')->firstOrFail();
        $coverage->update(['os_nombre' => 'Nombre posterior']);
        $changes = app(HistoryPresenter::class)->changes($audit);
        $this->assertSame('Cobertura original QA', collect($changes)->firstWhere('label', 'Obra social')['after']);
    }

    public function test_patient_history_and_active_filter_are_rendered_correctly(): void
    {
        [, $patient] = $this->fixture();
        Livewire::test(PatientDirectory::class)->call('show', $patient->pac_id)->assertSee('Historial de cambios')->assertSee('Autorizaciones');
        $this->get('/pacientes')->assertSeeHtml('<option value="activo">Activos</option>');
    }

    public function test_authorization_declared_schedule_warns_descriptively_without_blocking_save(): void
    {
        [, $patient, $coverage, $data] = $this->fixture();
        $other = Paciente::create([
            'pac_codigo' => 'QA-AUT-2',
            'pac_nombre_completo' => 'Paciente Dos Aut',
            'pac_dni' => '70000002',
            'pac_cli_id' => $patient->pac_cli_id,
            'pac_os_id' => $coverage->os_id,
            'pac_estado' => 'activo',
        ]);

        $this->create($patient, array_merge($data, [
            'schedule_note' => 'Lunes 10:45-11:30, Jueves 11:00-12:00',
        ]));

        $warnings = AuthorizationService::scheduleOverlapWarnings(
            $other->pac_id,
            'Lunes 11:00-11:45',
            '2026-01-01',
            '2026-12-31'
        );
        $this->assertNotEmpty($warnings);
        $this->assertStringContainsString('No bloquea el guardado', $warnings[0]);

        $savedOther = $this->create($other, array_merge($data, [
            'number' => 'AUT-SOLAPA-2',
            'schedule_note' => 'Lunes 11:00-11:45',
        ]));
        $this->assertSame('Lunes 11:00-11:45', $savedOther->aut_datos_confirmados['horario_declarado']);

        Livewire::test(PatientAuthorizations::class, ['patientId' => $other->pac_id])
            ->call('create')
            ->set('form.schedule_note', 'Lunes 11:00-11:45')
            ->set('form.from', '2026-01-01')
            ->set('form.to', '2026-12-31')
            ->assertSee('Aviso descriptivo de horarios en autorizaciones');
    }
}
