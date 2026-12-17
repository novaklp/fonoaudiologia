<?php

namespace Tests\Feature;

use App\Livewire\ScheduleDirectory;
use App\Models\AuditoriaLog;
use App\Models\Autorizacion;
use App\Models\Clinica;
use App\Models\HorarioPaciente;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\Usuario;
use App\Services\AgendaEventService;
use App\Services\AuditService;
use App\Services\AuthorizationService;
use App\Services\ScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ScheduleTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $user = Usuario::create(['usu_nombre' => 'Agenda QA', 'usu_email' => 'agenda@example.test', 'usu_password' => 'PruebaAgenda123!', 'usu_rol' => 'admin', 'usu_activo' => true]);
        $this->actingAs($user);
        $clinic = Clinica::create(['cli_nombre' => 'Sede agenda QA', 'cli_porcentaje_comision' => '25', 'cli_es_propio' => false]);
        $coverage = ObraSocial::create(['os_nombre' => 'Cobertura agenda QA', 'os_requiere_recibo' => false, 'os_porcentaje_facturacion' => '100']);
        $patient = Paciente::create(['pac_codigo' => 'QA-AGENDA-1', 'pac_nombre_completo' => 'Paciente agenda uno', 'pac_dni' => '80000001', 'pac_cli_id' => $clinic->cli_id, 'pac_os_id' => $coverage->os_id, 'pac_estado' => 'activo']);
        $other = $patient->replicate();
        $other->fill(['pac_codigo' => 'QA-AGENDA-2', 'pac_nombre_completo' => 'Paciente agenda dos', 'pac_dni' => '80000002'])->save();
        $data = ['day' => 1, 'start' => '09:00', 'duration' => 30, 'from' => '2026-01-01', 'to' => '2026-12-31', 'clinic_id' => $clinic->cli_id, 'authorization_id' => '', 'status' => 'activo', 'reason' => '', 'notes' => ''];

        return [$patient, $other, $data, $coverage];
    }

    private function save(Paciente $patient, array $data): HorarioPaciente
    {
        return app(ScheduleService::class)->save($patient->pac_id, null, $data);
    }

    private function reject(callable $action, string $key): void
    {
        $count = HorarioPaciente::count();
        $audits = AuditoriaLog::count();
        try {
            $action();
            $this->fail('Se esperaba rechazo: '.$key);
        } catch (ValidationException $error) {
            $this->assertArrayHasKey($key, $error->errors());
        }
        $this->assertDatabaseCount('horarios_paciente', $count);
        $this->assertDatabaseCount('auditoria_logs', $audits);
    }

    private function authorization(Paciente $patient, ObraSocial $coverage, bool $confirm = true, string $unit = 'semana'): Autorizacion
    {
        return app(AuthorizationService::class)->save($patient->pac_id, null, ['number' => 'AUT-AGENDA-QA', 'coverage_id' => $coverage->os_id, 'from' => '2026-01-01', 'to' => '2026-12-31', 'service' => 'Fonoaudiología', 'sessions' => 2, 'unit' => $unit, 'confirm' => $confirm]);
    }

    public function test_private_routes_and_patient_navigation(): void
    {
        $this->get('/agenda')->assertRedirect('/ingresar');
        [$patient] = $this->fixture();
        $this->get('/agenda')->assertOk()->assertSee('Agenda semanal');
        $this->get('/pacientes/'.$patient->pac_id.'/horarios')->assertOk()->assertSee('Horarios del paciente');
        $this->get('/pacientes')->assertSee(route('patient-schedules', $patient->pac_id));
    }

    public function test_all_three_durations_compute_end_on_server_and_audit(): void
    {
        [$patient,,$data] = $this->fixture();
        foreach ([30 => '09:30:00', 45 => '09:45:00', 60 => '10:00:00'] as $duration => $end) {
            $data['duration'] = $duration;
            $data['day'] = array_search($duration, [30, 45, 60], true) + 1;
            $row = $this->save($patient, $data + ['hor_fin' => '23:00']);
            $this->assertSame($end, $row->hor_fin);
            $this->assertSame($duration, $row->hor_duracion);
        }
        $this->assertDatabaseCount('horarios_paciente', 3);
        $this->assertDatabaseCount('auditoria_logs', 3);
    }

    public function test_partial_total_and_identical_overlaps_are_rejected_for_any_patient(): void
    {
        [$patient,$other,$data] = $this->fixture();
        $data['duration'] = 60;
        $this->save($patient, $data);
        foreach ([['09:00', 30], ['08:45', 30], ['09:45', 45], ['09:15', 30], ['08:45', 60]] as [$start,$duration]) {
            $this->reject(fn () => $this->save($other, array_replace($data, ['start' => $start, 'duration' => $duration])), 'start');
        }
        $this->reject(fn () => $this->save($patient, $data), 'start');
    }

    public function test_adjacent_sessions_before_and_after_and_other_days_are_allowed(): void
    {
        [$patient,$other,$data] = $this->fixture();
        $this->save($patient, $data);
        $this->save($other, array_replace($data, ['start' => '09:30']));
        $this->save($other, array_replace($data, ['start' => '08:30']));
        $this->save($other, array_replace($data, ['day' => 2]));
        $this->assertDatabaseCount('horarios_paciente', 4);
    }

    public function test_overlap_is_global_even_between_clinics(): void
    {
        [$patient,$other,$data] = $this->fixture();
        $this->save($patient, $data);
        $clinic = Clinica::create(['cli_nombre' => 'Otra sede QA', 'cli_porcentaje_comision' => '0', 'cli_es_propio' => true]);
        $this->reject(fn () => $this->save($other, array_replace($data, ['clinic_id' => $clinic->cli_id])), 'start');
    }

    public function test_disjoint_validities_and_intersections_without_shared_weekday_are_allowed(): void
    {
        [$patient,$other,$data] = $this->fixture();
        $data['from'] = '2026-01-05';
        $data['to'] = '2026-01-07';
        $this->save($patient, $data);
        $this->save($other, array_replace($data, ['from' => '2026-01-06', 'to' => '2026-01-12']));
        $this->save($other, array_replace($data, ['from' => '2027-01-01', 'to' => '2027-12-31']));
        $this->assertDatabaseCount('horarios_paciente', 3);
    }

    public function test_invalid_duration_dates_times_and_no_weekday_occurrence_are_rejected(): void
    {
        [$patient,,$data] = $this->fixture();
        foreach ([['duration', 20, 'duration'], ['day', 8, 'day'], ['start', '24:00', 'start'], ['start', '23:45', 'start'], ['to', '2025-12-31', 'to'], ['from', '2026-02-30', 'from'], ['clinic_id', 999999, 'clinic_id']] as [$field,$value,$error]) {
            $this->reject(fn () => $this->save($patient, array_replace($data, [$field => $value])), $error);
        }
        $this->reject(fn () => $this->save($patient, array_replace($data, ['from' => '2026-01-06', 'to' => '2026-01-07'])), 'from');
    }

    public function test_midnight_end_is_allowed_without_spilling_into_next_day(): void
    {
        [$patient,,$data] = $this->fixture();
        $this->assertSame('24:00:00', $this->save($patient, array_replace($data, ['start' => '23:30']))->hor_fin);
    }

    public function test_authorization_must_belong_to_patient_be_validated_and_cover_dates(): void
    {
        [$patient,$other,$data,$coverage] = $this->fixture();
        $auth = $this->authorization($patient, $coverage);
        $this->reject(fn () => $this->save($other, array_replace($data, ['authorization_id' => $auth->aut_id])), 'authorization_id');
        $this->reject(fn () => $this->save($patient, array_replace($data, ['authorization_id' => $auth->aut_id, 'to' => '2027-01-01'])), 'authorization_id');
        $pending = $this->authorization($patient, $coverage, false);
        $this->reject(fn () => $this->save($patient, array_replace($data, ['authorization_id' => $pending->aut_id])), 'authorization_id');
        $this->assertSame($auth->aut_id, $this->save($patient, array_replace($data, ['authorization_id' => $auth->aut_id]))->hor_aut_id);
    }

    public function test_weekly_frequency_blocks_third_session_and_monthly_does_not_get_converted(): void
    {
        [$patient,,$data,$coverage] = $this->fixture();
        $auth = $this->authorization($patient, $coverage);
        $data['authorization_id'] = $auth->aut_id;
        $this->save($patient, $data);
        $this->save($patient, array_replace($data, ['day' => 4]));
        $this->reject(fn () => $this->save($patient, array_replace($data, ['day' => 5])), 'authorization_id');
        $monthly = $this->authorization($patient, $coverage, true, 'mes');
        $this->save($patient, array_replace($data, ['day' => 5, 'authorization_id' => $monthly->aut_id]));
        $this->assertDatabaseCount('horarios_paciente', 3);
    }

    public function test_authorization_changes_cannot_invalidate_linked_schedules(): void
    {
        [$patient,,$data,$coverage] = $this->fixture();
        $auth = $this->authorization($patient, $coverage);
        $data['authorization_id'] = $auth->aut_id;
        $this->save($patient, $data);
        $this->save($patient, array_replace($data, ['day' => 4]));
        $input = ['coverage_id' => $coverage->os_id, 'from' => '2026-01-01', 'to' => '2026-12-31', 'service' => 'Fonoaudiología', 'sessions' => 2, 'unit' => 'semana', 'confirm' => true, 'reason' => 'Corrección QA'];
        foreach ([['confirm' => false], ['to' => '2026-06-30'], ['sessions' => 1]] as $change) {
            $this->reject(fn () => app(AuthorizationService::class)->save($patient->pac_id, $auth->aut_id, array_replace($input, $change), AuthorizationService::version($auth)), 'record');
        }
        $updated = app(AuthorizationService::class)->save($patient->pac_id, $auth->aut_id, $input, AuthorizationService::version($auth));
        $this->assertSame('validada', $updated->aut_estado);
    }

    public function test_cancellation_keeps_audit_and_releases_slot_then_reactivation_checks_conflict(): void
    {
        [$patient,$other,$data] = $this->fixture();
        $row = $this->save($patient, $data);
        $this->reject(fn () => app(ScheduleService::class)->save($patient->pac_id, $row->hor_id, $data, ScheduleService::version($row)), 'reason');
        $cancel = app(ScheduleService::class)->save($patient->pac_id, $row->hor_id, array_replace($data, ['status' => 'cancelado', 'reason' => 'Cambio de disponibilidad']), ScheduleService::version($row));
        $this->save($other, $data);
        $this->reject(fn () => app(ScheduleService::class)->save($patient->pac_id, $row->hor_id, array_replace($data, ['reason' => 'Reactivar']), ScheduleService::version($cancel)), 'start');
        $log = AuditoriaLog::where('aud_accion', 'cancelacion')->firstOrFail();
        $this->assertSame('activo', $log->aud_valores_anteriores['hor_estado']);
        $this->assertSame('cancelado', $log->aud_valores_nuevos['hor_estado']);
    }

    public function test_stale_forms_and_cross_patient_ids_cannot_overwrite_schedule(): void
    {
        [$patient,$other,$data] = $this->fixture();
        $row = $this->save($patient, $data);
        $component = Livewire::test(ScheduleDirectory::class, ['patientId' => $patient->pac_id])->call('edit', $row->hor_id);
        $row->update(['hor_notas' => 'Otra sesión']);
        $component->set('form.reason', 'Corrección')->call('save')->assertHasErrors('form.record');
        Livewire::test(ScheduleDirectory::class, ['patientId' => $other->pac_id])->call('edit', $row->hor_id)->assertNotFound();
        $this->assertSame('Otra sesión', $row->fresh()->hor_notas);
    }

    public function test_professional_can_consult_but_not_create_edit_or_save(): void
    {
        [$patient,,$data] = $this->fixture();
        $row = $this->save($patient, $data);
        $user = Usuario::create(['usu_nombre' => 'Profesional agenda QA', 'usu_email' => 'prof-agenda@example.test', 'usu_password' => 'PruebaAgenda123!', 'usu_rol' => 'profesional', 'usu_activo' => true]);
        $this->actingAs($user);
        $this->get('/agenda')->assertOk()->assertDontSee('＋ Agregar franja');
        $component = Livewire::test(ScheduleDirectory::class, ['patientId' => $patient->pac_id]);
        $component->call('show', $row->hor_id)->assertSee('Historial de cambios');
        Livewire::test(ScheduleDirectory::class)->call('create')->assertForbidden();
        Livewire::test(ScheduleDirectory::class)->call('edit', $row->hor_id)->assertForbidden();
        Livewire::test(ScheduleDirectory::class)->call('save')->assertForbidden();
    }

    public function test_save_is_atomic_when_audit_fails(): void
    {
        [$patient,,$data] = $this->fixture();
        $this->mock(AuditService::class)->shouldReceive('record')->once()->andThrow(new \RuntimeException('Auditoría QA falló'));
        try {
            $this->save($patient, $data);
            $this->fail('Debe fallar');
        } catch (\RuntimeException $e) {
            $this->assertSame('Auditoría QA falló', $e->getMessage());
        }
        $this->assertDatabaseCount('horarios_paciente', 0);
    }

    public function test_week_agenda_shows_actual_dates_and_respects_clinic_filter(): void
    {
        [$patient,,$data] = $this->fixture();
        $this->save($patient, array_replace($data, ['from' => '2026-01-06', 'to' => '2026-01-12']));
        Livewire::test(ScheduleDirectory::class)->set('weekOf', '2026-01-05')->assertDontSee('Paciente agenda uno');
        Livewire::test(ScheduleDirectory::class)->set('weekOf', '2026-01-12')->assertSee('Paciente agenda uno')->set('clinic', '99999')->assertDontSee('Paciente agenda uno');
        Livewire::test(ScheduleDirectory::class)->set('weekOf', 'invalid')->assertHasErrors('weekOf');
    }

    public function test_inactive_patient_cannot_receive_or_reactivate_active_schedule(): void
    {
        [$patient, $other, $data] = $this->fixture();
        $patient->update([
            'pac_estado' => 'baja',
            'pac_nota_estado' => 'Alta médica',
            'pac_fecha_baja' => '2026-01-10',
        ]);

        $this->reject(fn () => $this->save($patient, $data), 'status');

        $slot = $this->save($other, $data);
        $other->update([
            'pac_estado' => 'baja',
            'pac_nota_estado' => 'Finalizó',
            'pac_fecha_baja' => '2026-02-01',
        ]);
        app(ScheduleService::class)->save($other->pac_id, $slot->hor_id, array_replace($data, ['status' => 'cancelado', 'reason' => 'Baja']), ScheduleService::version($slot));
        $cancelled = $slot->fresh();
        $this->reject(fn () => app(ScheduleService::class)->save($other->pac_id, $cancelled->hor_id, array_replace($data, ['status' => 'activo', 'reason' => 'Intento']), ScheduleService::version($cancelled)), 'status');

        Livewire::test(ScheduleDirectory::class)
            ->call('create')
            ->assertDontSee('80000001')
            ->assertDontSee('80000002');
    }

    public function test_selecting_patient_in_agenda_prefills_clinic_and_lists_only_validated_authorizations(): void
    {
        [$patient, , , $coverage] = $this->fixture();
        $pending = app(AuthorizationService::class)->save($patient->pac_id, null, [
            'coverage_id' => $coverage->os_id,
            'number' => 'AUT-PEND-1',
            'confirm' => false,
        ]);
        $validated = app(AuthorizationService::class)->save($patient->pac_id, null, [
            'coverage_id' => $coverage->os_id,
            'number' => 'AUT-VAL-1',
            'from' => '2026-01-01',
            'to' => '2026-12-31',
            'service' => 'Fonoaudiología',
            'confirm' => true,
        ]);

        Livewire::test(ScheduleDirectory::class)
            ->call('create')
            ->set('form.patient_id', (string) $patient->pac_id)
            ->assertSet('form.clinic_id', (string) $patient->pac_cli_id)
            ->assertSee('AUT-VAL-1')
            ->assertDontSee('AUT-PEND-1');
    }

    public function test_punctual_events_absence_slot_release_breaks_and_day_week_month_views(): void
    {
        [$patient, $other, $data] = $this->fixture();
        $slot = $this->save($patient, $data); // Lunes 09:00-09:30

        // Turno puntual que choca con franja activa sin ausencia debe fallar
        $this->reject(fn () => app(AgendaEventService::class)->save(null, [
            'date' => '2026-01-12',
            'type' => 'turno_puntual',
            'patient_id' => $other->pac_id,
            'clinic_id' => $other->pac_cli_id,
            'start' => '09:00',
            'duration' => 30,
            'note' => 'Choque',
        ]), 'start');

        // Marcar no_asiste en 2026-01-12 libera el hueco solo ese día
        $absence = app(AgendaEventService::class)->save(null, [
            'date' => '2026-01-12',
            'type' => 'no_asiste',
            'schedule_id' => $slot->hor_id,
            'note' => 'Avisó falta',
        ]);
        $this->assertSame('no_asiste', $absence->age_tipo);

        $punctual = app(AgendaEventService::class)->save(null, [
            'date' => '2026-01-12',
            'type' => 'turno_puntual',
            'patient_id' => $other->pac_id,
            'clinic_id' => $other->pac_cli_id,
            'start' => '09:00',
            'duration' => 30,
            'note' => 'Recupera turno',
        ]);
        $this->assertSame('turno_puntual', $punctual->age_tipo);

        $break = app(AgendaEventService::class)->save(null, [
            'date' => '2026-01-12',
            'type' => 'descanso',
            'start' => '12:15',
            'duration' => 15,
            'note' => 'DESCANSO',
        ]);
        $this->assertSame('descanso', $break->age_tipo);

        Livewire::test(ScheduleDirectory::class)
            ->call('openDay', '2026-01-12')
            ->assertSee('No asiste')
            ->assertSee('Turno puntual')
            ->assertSee('DESCANSO')
            ->call('setViewMode', 'month')
            ->assertSee('Paciente agenda uno');

        $whatsapp = app(AgendaEventService::class)->whatsappText(CarbonImmutable::parse('2026-01-12'));
        $this->assertStringContainsString('Paciente agenda uno', $whatsapp);
        $this->assertStringContainsString('DESCANSO', $whatsapp);

        app(AgendaEventService::class)->remove($break->age_id);
        $this->assertDatabaseMissing('agenda_eventos', ['age_id' => $break->age_id]);
        $this->assertDatabaseHas('auditoria_logs', [
            'aud_entidad' => 'agenda_eventos',
            'aud_entidad_id' => $break->age_id,
            'aud_accion' => 'eliminacion',
        ]);
    }

    public function test_agenda_pdf_requires_auth_allows_admin_and_professional_and_validates_filters(): void
    {
        $this->get('/agenda/pdf')->assertRedirect('/ingresar');

        [$patient, , $data] = $this->fixture();
        $this->save($patient, $data);

        $this->get('/agenda/pdf?view=day&date=2026-01-12')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('x-content-type-options', 'nosniff');

        $this->get('/agenda/pdf?view=week&date=2026-01-12')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->get('/agenda/pdf?view=invalid')->assertSessionHasErrors('view');

        $professional = Usuario::create([
            'usu_nombre' => 'Profesional Agenda',
            'usu_email' => 'prof-agenda@example.test',
            'usu_password' => 'PruebaAgenda123!',
            'usu_rol' => 'profesional',
            'usu_activo' => true,
        ]);
        $this->actingAs($professional)
            ->get('/agenda/pdf?view=day&date=2026-01-12')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_agenda_json_feed_and_quick_actions_work_for_admin_and_professional(): void
    {
        $this->get('/agenda/eventos?start=2026-01-12&end=2026-01-19')->assertRedirect('/ingresar');

        [$patient, $other, $data, $coverage] = $this->fixture();
        $slot = $this->save($patient, $data); // Lunes 09:00-09:30

        app(AuthorizationService::class)->save($other->pac_id, null, [
            'coverage_id' => $coverage->os_id,
            'number' => 'AUT-FEED-1',
            'from' => '2026-01-01',
            'to' => '2026-12-31',
            'service' => 'Fonoaudiología',
            'confirm' => true,
        ]);
        $otherSlot = $this->save($other, array_replace($data, ['day' => 2, 'start' => '10:00']));

        app(AgendaEventService::class)->save(null, [
            'date' => '2026-01-12',
            'type' => 'descanso',
            'start' => '12:15',
            'duration' => 15,
            'note' => 'DESCANSO',
        ]);

        $response = $this->getJson('/agenda/eventos?start=2026-01-12&end=2026-01-18')
            ->assertOk()
            ->assertHeader('x-content-type-options', 'nosniff');

        $payload = collect($response->json());
        $slotEvent = $payload->firstWhere('id', 'slot-'.$slot->hor_id.'-2026-01-12');
        $otherEvent = $payload->firstWhere('id', 'slot-'.$otherSlot->hor_id.'-2026-01-13');
        $this->assertNotNull($slotEvent);
        $this->assertContains('fc-tone-pending_auth', $slotEvent['classNames']);
        $this->assertNotNull($otherEvent);
        $this->assertContains('fc-tone-authorized', $otherEvent['classNames']);
        $this->assertTrue($payload->contains(fn ($e) => in_array('fc-tone-break', $e['classNames'], true)));

        // Filtro por sede inexistente falla validación JSON
        $this->getJson('/agenda/eventos?start=2026-01-12&end=2026-01-18&clinic=999999')
            ->assertStatus(422);

        // Acciones rápidas Livewire sobre turno y hueco vacío
        Livewire::test(ScheduleDirectory::class)
            ->call('inspectSlot', $slot->hor_id, '2026-01-12')
            ->assertSet('showQuickAction', true)
            ->assertSee('Asistencia confirmada')
            ->call('quickMarkSlot', $slot->hor_id, '2026-01-12', 'asistencia_confirmada')
            ->assertSet('showQuickAction', false)
            ->assertDispatched('agenda-updated')
            ->call('createAtSlot', '2026-01-14', '14:30')
            ->assertSet('showForm', true)
            ->assertSet('form.day', '3')
            ->assertSet('form.start', '14:30')
            ->call('openEventAtSlot', '2026-01-14', '15:00', 'turno_puntual')
            ->assertSet('showEventForm', true)
            ->assertSet('eventForm.date', '2026-01-14')
            ->assertSet('eventForm.start', '15:00');

        $this->assertDatabaseHas('agenda_eventos', [
            'age_hor_id' => $slot->hor_id,
            'age_tipo' => 'asistencia_confirmada',
        ]);

        // Profesional puede leer el feed JSON pero no marcar asistencia
        $professional = Usuario::create([
            'usu_nombre' => 'Profesional Feed',
            'usu_email' => 'prof-feed@example.test',
            'usu_password' => 'PruebaAgenda123!',
            'usu_rol' => 'profesional',
            'usu_activo' => true,
        ]);
        $this->actingAs($professional)
            ->getJson('/agenda/eventos?start=2026-01-12&end=2026-01-18')
            ->assertOk();

        Livewire::actingAs($professional)
            ->test(ScheduleDirectory::class)
            ->call('quickMarkSlot', $slot->hor_id, '2026-01-12', 'no_asiste')
            ->assertForbidden();
    }
}
