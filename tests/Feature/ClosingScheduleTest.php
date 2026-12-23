<?php

namespace Tests\Feature;

use App\Mail\ClosingActivityCreatedMail;
use App\Mail\ClosingDeadlineAlertMail;
use App\Mail\ClosingStatusChangedMail;
use App\Models\ClosingActivity;
use App\Models\ClosingAlert;
use App\Models\ClosingArea;
use App\Models\ClosingAreaAlias;
use App\Models\ClosingDeadline;
use App\Models\ClosingField;
use App\Models\ClosingResponsible;
use App\Models\ClosingResponsibleAlias;
use App\Models\ClosingSchedule;
use App\Models\ClosingStatus;
use App\Models\Role;
use App\Models\User;
use App\Services\ClosingAlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ClosingScheduleTest extends TestCase
{
    use RefreshDatabase;

    private const ALL = ['closing.view_all', 'closing.create', 'closing.edit', 'closing.status', 'closing.toggle', 'closing.import', 'closing.export', 'closing.alerts', 'closing.settings'];

    protected function setUp(): void
    {
        parent::setUp();
        ClosingStatus::flushCache();
        $this->travelTo('2026-12-15 08:00:00');
    }

    private function userWith(array $permissions = self::ALL, array $attributes = []): User
    {
        $role = Role::create([
            'name' => 'Rol prueba ' . Role::count(),
            'slug' => 'rol-prueba-' . Role::count(),
            'permissions' => $permissions,
            'is_active' => true,
        ]);

        return User::factory()->create($attributes + ['role' => $role->slug, 'area' => 'Financiera']);
    }

    /** Excel con los mismos casos del archivo real. */
    private function fixtureFile(): UploadedFile
    {
        $spreadsheet = new Spreadsheet();

        $hidden = $spreadsheet->getActiveSheet();
        $hidden->setTitle('2013');
        $hidden->fromArray(['Area', 'Responsable', 'Concepto', 'Enero'], null, 'A1');
        $hidden->fromArray(['Histórica', 'Nadie', 'No debe importarse', '01/01/2013'], null, 'A2');
        $hidden->setSheetState(Worksheet::SHEETSTATE_HIDDEN);

        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('CRONOGRAMA 2026');
        $sheet->setCellValue('A1', 'CRONOGRAMA 2026');
        $sheet->mergeCells('A1:C1');
        $sheet->fromArray(['Area', 'Responsable', 'Concepto', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'], null, 'A2');

        $date = fn (string $d) => ExcelDate::PHPToExcel(new \DateTime($d));

        // Fila 3: actividad normal.
        $sheet->fromArray(['Operaciones', 'Dugar Burgos', 'Provisiones de ingresos', $date('2026-01-23'), $date('2026-02-24'), $date('2026-03-26')], null, 'A3');
        $sheet->setCellValue('O3', $date('2026-12-21'));
        // Fila 4: varios responsables, N/A y celdas vacías, fecha de diciembre en enero del mismo año.
        $sheet->fromArray(['Nomina', 'Erica Paez / Katherin Baron y Yenifer Beltran', 'Reporte CGR Personal y costos', null, $date('2026-02-12'), 'N/A'], null, 'A4');
        $sheet->setCellValue('O4', $date('2026-01-06'));
        $sheet->getComment('E4')->getText()->createTextRun("Karina Moscoso Arango:\nEntregar a más tardar 12 medio día.");
        // Fila 5: fórmula.
        $sheet->fromArray(['Nomina', 'Cristian Melo', 'Detalle de descuentos', '=D3+7'], null, 'A5');
        // Filas 6-7: actividad combinada con segunda línea de fechas.
        $sheet->fromArray(['Recepcion', 'Andres Fajardo', 'Cierre radicacion en recepcion', $date('2026-01-16')], null, 'A6');
        $sheet->setCellValue('D7', $date('2026-01-20'));
        $sheet->mergeCells('A6:A7');
        $sheet->mergeCells('B6:B7');
        $sheet->mergeCells('C6:C7');
        // Fila 8: nota al pie; fila 10: sección combinada horizontalmente; fila 11: actividad de la sección.
        $sheet->setCellValue('A8', '*Por favor ver comentarios adjuntos de las celdas resaltadas.');
        $sheet->setCellValue('A10', 'ANEXOS PARA IMPUESTOS');
        $sheet->mergeCells('A10:B10');
        $sheet->fromArray(['Financiera', 'Erica Paez', 'Anexo Cartera', $date('2026-02-03')], null, 'A11');

        $spreadsheet->setActiveSheetIndex(1);
        $path = tempnam(sys_get_temp_dir(), 'cron') . '.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, 'CRONOGRAMA CIERRE CONTABLE 2026.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function makeActivity(array $months = [], array $responsibleEmails = ['dugar@colvanet.com']): ClosingActivity
    {
        $schedule = ClosingSchedule::forYear(2027);
        $activity = $schedule->activities()->create([
            'id_areas_cierre' => ClosingArea::findOrCreateByName('Operaciones')->id_areas_cierre,
            'concepto' => 'Provisiones de ingresos',
            'orden' => 1,
            'is_active' => true,
        ]);

        $ids = [];
        foreach ($responsibleEmails as $i => $email) {
            $ids[] = ClosingResponsible::query()->create(['nombre' => "Responsable {$i}", 'correos' => $email, 'is_active' => true])->id_responsables_cierre;
        }
        $activity->responsibles()->sync($ids);

        foreach ($months as $month => $value) {
            $activity->deadlines()->create($value === 'N/A'
                ? ['mes' => $month, 'no_aplica' => true]
                : ['mes' => $month, 'fecha_vencimiento' => $value]);
        }

        return $activity->fresh();
    }

    // ------------------------------------------------------------------ Permisos y navegación

    public function test_navigation_includes_cronograma_cierre_under_financiera(): void
    {
        $financial = collect(config('navigation.items'))->firstWhere('name', 'Financiera');
        $child = collect($financial['children'])->firstWhere('route', 'financial.closing.index');

        $this->assertNotNull($child);
        $this->assertSame('Cronograma Cierre', $child['name']);
        $this->assertSame(['closing.view_own', 'closing.view_all'], $child['permission']);
        $this->assertContains('closing.view_own', $financial['permission']);
        $this->assertContains('closing.view_all', $financial['permission']);
    }

    public function test_permissions_are_enforced(): void
    {
        $viewer = $this->userWith(['closing.view_all']);
        $activity = $this->makeActivity([3 => '2027-03-26']);

        $this->actingAs($viewer)->get(route('financial.closing.index'))->assertOk();
        $this->actingAs($viewer)->get(route('financial.closing.create'))->assertForbidden();
        $this->actingAs($viewer)->get(route('financial.closing.import.form'))->assertForbidden();
        $this->actingAs($viewer)->get(route('financial.closing.export'))->assertForbidden();
        $this->actingAs($viewer)->get(route('financial.closing.alerts'))->assertForbidden();
        $this->actingAs($viewer)->get(route('financial.closing.settings.index'))->assertForbidden();
        $this->actingAs($viewer)->post(route('financial.closing.toggle', $activity))->assertForbidden();
        $this->actingAs($viewer)->patchJson(route('financial.closing.cell', [$activity, 3]), ['fecha' => '2027-03-30'])->assertForbidden();

        $this->actingAs($this->userWith([]))->get(route('financial.closing.index'))->assertForbidden();
    }

    public function test_role_permission_catalog_includes_closing_permissions(): void
    {
        $catalog = \App\Http\Controllers\RoleController::permissions();

        $this->assertArrayHasKey('financial_closing', $catalog);
        foreach ([...array_diff(self::ALL, ['closing.import']), 'closing.view_own'] as $permission) {
            $this->assertArrayHasKey($permission, $catalog['financial_closing']['items']);
        }
        $this->assertArrayNotHasKey('closing.view', $catalog['financial_closing']['items']);
        // La importación se quitó de la interfaz: tampoco se ofrece en Roles y permisos.
        $this->assertArrayNotHasKey('closing.import', $catalog['financial_closing']['items']);
        $this->assertStringStartsWith('Ver actividades propias', $catalog['financial_closing']['items']['closing.view_own']);
        $this->assertStringStartsWith('Ver todas las actividades', $catalog['financial_closing']['items']['closing.view_all']);
    }

    /** Dos actividades del 2027: una asignada al usuario como responsable y otra de otra persona. */
    private function ownAndOtherActivities(User $user): array
    {
        $own = $this->makeActivity([3 => '2027-03-26']);
        $own->update(['concepto' => 'Conciliación propia']);
        ClosingResponsible::query()->find($own->responsibles->first()->id_responsables_cierre)->update(['user_id' => $user->id]);

        $other = $this->makeActivity([3 => '2027-03-27'], []);
        $other->update(['concepto' => 'Provisión ajena', 'orden' => 2]);
        $other->responsibles()->sync([ClosingResponsible::query()->create(['nombre' => 'Otra persona', 'correos' => 'otra@colvanet.com', 'is_active' => true])->id_responsables_cierre]);

        return [$own->fresh(), $other->fresh()];
    }

    private function exportedConcepts(User $user): array
    {
        $response = $this->actingAs($user)->get(route('financial.closing.export', ['anio' => 2027]))->assertOk();
        $sheet = IOFactory::load($response->getFile()->getPathname())->getSheetByName('CRONOGRAMA 2027');

        return collect($sheet->toArray())->flatten()->filter(fn ($v) => in_array($v, ['Conciliación propia', 'Provisión ajena'], true))->values()->all();
    }

    public function test_view_own_permission_shows_only_activities_where_user_is_responsible(): void
    {
        $user = $this->userWith(['closing.view_own', 'closing.edit', 'closing.toggle', 'closing.export', 'closing.alerts']);
        [$own, $other] = $this->ownAndOtherActivities($user);

        $this->actingAs($user)->get(route('financial.closing.index', ['anio' => 2027]))
            ->assertOk()
            ->assertSee('Estás viendo únicamente las actividades en las que estás asignado como responsable o en copia.')
            ->assertSee('Conciliación propia')
            ->assertDontSee('Provisión ajena')
            ->assertSee(route('financial.closing.edit', $own))
            ->assertDontSee(route('financial.closing.edit', $other));

        // Consultas: exportación e historial de alertas también quedan restringidos.
        $this->assertSame(['Conciliación propia'], $this->exportedConcepts($user));
        $this->actingAs($user)->get(route('financial.closing.alerts'))
            ->assertOk()
            ->assertSee('Conciliación propia')
            ->assertDontSee('Provisión ajena');

        // Una actividad ajena no se puede abrir ni modificar aunque se conozca la URL.
        $this->actingAs($user)->get(route('financial.closing.edit', $other))->assertForbidden();
        $this->actingAs($user)->put(route('financial.closing.update', $other), ['concepto' => 'X'])->assertForbidden();
        $this->actingAs($user)->post(route('financial.closing.toggle', $other))->assertForbidden();
        $this->actingAs($user)->patchJson(route('financial.closing.cell', [$other, 3]), ['fecha' => '2027-03-30'])->assertForbidden();
        $this->assertTrue($other->fresh()->is_active);
        $this->assertSame('2027-03-27', $other->deadlinesByMonth()[3]->fecha_vencimiento->toDateString());

        // Las propias sí.
        $this->actingAs($user)->get(route('financial.closing.edit', $own))->assertOk();
        $this->actingAs($user)->patchJson(route('financial.closing.cell', [$own, 3]), ['fecha' => '2027-03-30'])->assertOk();
        $this->actingAs($user)->post(route('financial.closing.toggle', $own))->assertRedirect();
        $this->assertFalse($own->fresh()->is_active);
    }

    public function test_view_all_permission_shows_every_activity_and_prevails_over_own(): void
    {
        $both = $this->userWith(['closing.view_own', 'closing.view_all', 'closing.edit', 'closing.export']);
        [, $other] = $this->ownAndOtherActivities($both);

        foreach ([$this->userWith(['closing.view_all', 'closing.edit', 'closing.export']), $both] as $user) {

            $this->actingAs($user)->get(route('financial.closing.index', ['anio' => 2027]))
                ->assertOk()
                ->assertSee('Conciliación propia')
                ->assertSee('Provisión ajena')
                ->assertDontSee('Estás viendo únicamente');
            $this->assertSame(['Conciliación propia', 'Provisión ajena'], $this->exportedConcepts($user));
            $this->actingAs($user)->get(route('financial.closing.edit', $other))->assertOk();
        }
    }

    public function test_without_view_permissions_no_activity_is_visible(): void
    {
        $user = $this->userWith(['closing.edit', 'closing.toggle', 'closing.export', 'closing.alerts']);
        [$own] = $this->ownAndOtherActivities($user);

        $this->actingAs($user)->get(route('financial.closing.index', ['anio' => 2027]))->assertForbidden();
        $this->actingAs($user)->get(route('financial.closing.edit', $own))->assertForbidden();
        $this->actingAs($user)->post(route('financial.closing.toggle', $own))->assertForbidden();
        $this->assertSame([], $this->exportedConcepts($user));
        $this->actingAs($user)->get(route('financial.closing.alerts'))
            ->assertOk()
            ->assertDontSee('Conciliación propia')
            ->assertDontSee('Provisión ajena');

        // Ni el menú Financiera → Cronograma Cierre ni la pestaña Cronograma se muestran.
        $this->actingAs($user)->get(route('financial.closing.alerts'))
            ->assertDontSee('href="' . route('financial.closing.index') . '"', false)
            ->assertDontSee('href="' . route('financial.closing.index') . '?', false);

        // El usuario con "propias" que no es responsable de nada ve el cronograma vacío.
        $this->actingAs($this->userWith(['closing.view_own']))->get(route('financial.closing.index', ['anio' => 2027]))
            ->assertOk()
            ->assertSee('No tienes actividades asignadas')
            ->assertDontSee('Conciliación propia');
    }

    public function test_existing_roles_with_old_view_permission_keep_seeing_all_activities(): void
    {
        $role = Role::create(['name' => 'Rol antiguo', 'slug' => 'rol-antiguo', 'permissions' => ['closing.view', 'closing.status'], 'is_active' => true]);

        $migration = require database_path('migrations/2026_12_16_100200_split_closing_view_permission.php');
        $migration->up();

        $this->assertEqualsCanonicalizing(['closing.status', 'closing.view_all'], $role->fresh()->permissions);
    }

    public function test_import_permission_is_removed_from_existing_roles(): void
    {
        $role = Role::create(['name' => 'Rol con importar', 'slug' => 'rol-importar', 'permissions' => ['closing.view_all', 'closing.import', 'closing.export'], 'is_active' => true]);

        (require database_path('migrations/2026_12_16_100300_remove_closing_import_permission.php'))->up();

        $this->assertEqualsCanonicalizing(['closing.view_all', 'closing.export'], $role->fresh()->permissions);
        $this->actingAs(User::factory()->create(['role' => 'rol-importar']))
            ->get(route('financial.closing.import.form'))
            ->assertForbidden();
    }

    // ------------------------------------------------------------------ Importación

    public function test_import_reads_visible_sheet_with_all_excel_cases(): void
    {
        Mail::fake();
        $user = $this->userWith();

        $this->actingAs($user)
            ->post(route('financial.closing.import'), ['archivo' => $this->fixtureFile()])
            ->assertRedirect(route('financial.closing.import.form'))
            ->assertSessionHas('import_report', fn ($report) => $report['activities'] === 6
                && $report['created'] === 6
                && $report['ignored_sheets'] === ['2013']
                && $report['errors'] === []);

        $schedule = ClosingSchedule::query()->where('anio', 2026)->firstOrFail();
        $this->assertSame(6, $schedule->activities()->count());
        $this->assertDatabaseMissing('actividades_cierre', ['concepto' => 'No debe importarse']);
        $this->assertStringContainsString('Por favor ver comentarios', $schedule->observaciones);

        // Fechas independientes por mes.
        $first = ClosingActivity::query()->where('concepto', 'Provisiones de ingresos')->firstOrFail();
        $this->assertSame(['2026-01-23', '2026-02-24', '2026-03-26', '2026-12-21'], $first->deadlines->map(fn ($d) => $d->fecha_vencimiento->toDateString())->all());

        // Varios responsables, N/A, celdas vacías, comentario y fecha de otro año sin modificar.
        $cgr = ClosingActivity::query()->where('concepto', 'Reporte CGR Personal y costos')->with(['responsibles', 'deadlines'])->firstOrFail();
        $this->assertEqualsCanonicalizing(['Erica Paez', 'Katherin Baron', 'Yenifer Beltran'], $cgr->responsibles->pluck('nombre')->all());
        $byMonth = $cgr->deadlinesByMonth();
        $this->assertArrayNotHasKey(1, $byMonth);
        $this->assertTrue($byMonth[3]->no_aplica);
        $this->assertNull($byMonth[3]->fecha_vencimiento);
        $this->assertSame('Entregar a más tardar 12 medio día. (Karina Moscoso Arango)', $byMonth[2]->observaciones);
        $this->assertSame('2026-01-06', $byMonth[12]->fecha_vencimiento->toDateString());
        $this->assertTrue($byMonth[12]->requiere_revision);
        $this->assertStringContainsString('2027', $byMonth[12]->nota_revision);

        // Fórmula: valor calculado y fórmula de origen.
        $formula = ClosingActivity::query()->where('concepto', 'Detalle de descuentos')->firstOrFail()->deadlinesByMonth()[1];
        $this->assertSame('2026-01-30', $formula->fecha_vencimiento->toDateString());
        $this->assertTrue($formula->es_calculada);
        $this->assertSame('=D3+7', $formula->formula_origen);

        // Fila combinada con segunda línea de fechas.
        $this->assertDatabaseHas('actividades_cierre', ['concepto' => 'Cierre radicacion en recepcion (2.º corte)']);

        // Sección especial.
        $this->assertSame('ANEXOS PARA IMPUESTOS', ClosingActivity::query()->where('concepto', 'Anexo Cartera')->value('seccion'));
        $this->assertNull(ClosingActivity::query()->where('concepto', 'Provisiones de ingresos')->value('seccion'));
    }

    public function test_reimport_does_not_duplicate_and_keeps_status(): void
    {
        Mail::fake();
        $user = $this->userWith();
        $this->actingAs($user)->post(route('financial.closing.import'), ['archivo' => $this->fixtureFile()]);

        $deadline = ClosingActivity::query()->where('concepto', 'Provisiones de ingresos')->firstOrFail()->deadlinesByMonth()[1];
        $deadline->update(['id_estados_cierre' => ClosingStatus::completedId()]);

        // Fecha de diciembre en enero ya validada en ColvaOne y actividad pendiente de revisión.
        $cgr = ClosingActivity::query()->where('concepto', 'Reporte CGR Personal y costos')->firstOrFail();
        $december = $cgr->deadlinesByMonth()[12];
        $this->assertTrue($december->requiere_revision);
        $december->update(['requiere_revision' => false, 'nota_revision' => null]);
        $cgr->update(['requiere_revision' => true, 'nota_revision' => 'Confirmar responsables.']);

        $this->actingAs($user)
            ->post(route('financial.closing.import'), ['archivo' => $this->fixtureFile()])
            ->assertSessionHas('import_report', fn ($r) => $r['created'] === 0 && $r['unchanged'] === 6);

        $this->assertSame(6, ClosingActivity::query()->count());
        $this->assertSame(ClosingStatus::completedId(), $deadline->fresh()->id_estados_cierre);
        $this->assertFalse($december->fresh()->requiere_revision);
        $this->assertTrue($cgr->fresh()->requiere_revision);
        $this->assertSame('Confirmar responsables.', $cgr->fresh()->nota_revision);
    }

    public function test_import_rejects_invalid_files(): void
    {
        $user = $this->userWith();

        $this->actingAs($user)->post(route('financial.closing.import'), [])->assertSessionHasErrors('archivo');

        $empty = new Spreadsheet();
        $empty->getActiveSheet()->setTitle('Hoja1')->setCellValue('A1', 'Sin encabezados');
        $path = tempnam(sys_get_temp_dir(), 'bad') . '.xlsx';
        (new Xlsx($empty))->save($path);

        $this->actingAs($user)
            ->post(route('financial.closing.import'), ['archivo' => new UploadedFile($path, 'malo.xlsx', null, null, true)])
            ->assertSessionHasErrors('archivo');

        $this->assertSame(0, ClosingActivity::query()->count());
    }

    // ------------------------------------------------------------------ Vista, exportación y plantilla

    public function test_index_shows_excel_like_grid_and_filters(): void
    {
        $user = $this->userWith();
        $activity = $this->makeActivity([1 => '2027-01-23', 2 => 'N/A']);
        $other = ClosingSchedule::forYear(2027)->activities()->create([
            'id_areas_cierre' => ClosingArea::findOrCreateByName('Compras')->id_areas_cierre,
            'concepto' => 'Activos menor cuantia',
            'orden' => 2,
            'is_active' => true,
        ]);

        $this->actingAs($user)->get(route('financial.closing.index', ['anio' => 2027]))
            ->assertOk()
            ->assertSee('Área')->assertSee('Responsable')->assertSee('Concepto')
            ->assertSee('Enero')->assertSee('Diciembre')
            ->assertSee('23/01/2027')->assertSee('N/A')
            ->assertSee('Provisiones de ingresos')->assertSee('Activos menor cuantia');

        $this->actingAs($user)->get(route('financial.closing.index', ['anio' => 2027, 'search' => 'menor']))
            ->assertSee('Activos menor cuantia')->assertDontSee('Provisiones de ingresos');

        $this->actingAs($user)->get(route('financial.closing.index', ['anio' => 2027, 'area' => $activity->id_areas_cierre]))
            ->assertSee('Provisiones de ingresos')->assertDontSee('Activos menor cuantia');

        $this->actingAs($user)->get(route('financial.closing.index', ['anio' => 2027, 'mes' => 1]))
            ->assertSee('Provisiones de ingresos')->assertDontSee('Activos menor cuantia');

        $responsible = $activity->responsibles->first();
        $this->actingAs($user)->get(route('financial.closing.index', ['anio' => 2027, 'responsable' => $responsible->id_responsables_cierre]))
            ->assertSee('Provisiones de ingresos')->assertDontSee('Activos menor cuantia');

        $this->assertNotNull($other);
    }

    public function test_index_indicators_distinguish_due_states(): void
    {
        $activity = $this->makeActivity([1 => '2026-12-10', 2 => '2026-12-15', 3 => '2026-12-18', 4 => '2027-04-20', 5 => 'N/A']);
        $completed = $activity->deadlinesByMonth()[4];
        $completed->update(['id_estados_cierre' => ClosingStatus::completedId()]);
        $byMonth = $activity->fresh()->deadlinesByMonth();

        $this->assertSame('vencido', $byMonth[1]->indicator()['key']);
        $this->assertSame('hoy', $byMonth[2]->indicator()['key']);
        $this->assertSame('proximo', $byMonth[3]->indicator()['key']);
        $this->assertSame('completado', $byMonth[4]->indicator()['key']);
        $this->assertSame('no_aplica', $byMonth[5]->indicator()['key']);

        $this->actingAs($this->userWith())->get(route('financial.closing.index', ['anio' => 2027, 'indicador' => 'hoy']))
            ->assertOk()->assertSee('Vence hoy');
    }

    public function test_export_downloads_excel_that_can_be_reimported(): void
    {
        Mail::fake();
        $user = $this->userWith();
        $this->actingAs($user)->post(route('financial.closing.import'), ['archivo' => $this->fixtureFile()]);

        $response = $this->actingAs($user)->get(route('financial.closing.export', ['anio' => 2026]));
        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml', $response->headers->get('Content-Type'));

        $path = $response->getFile()->getPathname();
        $sheet = IOFactory::load($path)->getSheetByName('CRONOGRAMA 2026');
        $this->assertSame('Area', $sheet->getCell('A2')->getValue());
        $this->assertSame('Diciembre', $sheet->getCell('O2')->getValue());

        $copy = tempnam(sys_get_temp_dir(), 'exp') . '.xlsx';
        copy($path, $copy);

        $this->actingAs($user)
            ->post(route('financial.closing.import'), ['archivo' => new UploadedFile($copy, 'export.xlsx', null, null, true)])
            ->assertSessionHas('import_report', fn ($r) => $r['created'] === 0);

        $this->assertSame(6, ClosingActivity::query()->count());
    }

    public function test_inactive_filter_shows_only_inactive_activities(): void
    {
        $user = $this->userWith();
        $schedule = ClosingSchedule::forYear(2026);
        $area = ClosingArea::findOrCreateByName('Contabilidad');
        foreach (['Activa uno' => true, 'Activa dos' => true, 'Inactiva uno' => false, 'Inactiva dos' => false] as $concept => $active) {
            $schedule->activities()->create(['id_areas_cierre' => $area->id_areas_cierre, 'concepto' => $concept, 'orden' => 1, 'is_active' => $active]);
        }

        $this->actingAs($user)->get(route('financial.closing.index', ['anio' => 2026]))
            ->assertOk()
            ->assertSee('Activa uno')
            ->assertSee('Activa dos')
            ->assertDontSee('Inactiva uno');

        $this->actingAs($user)->get(route('financial.closing.index', ['anio' => 2026, 'inactivas' => 1]))
            ->assertOk()
            ->assertSee('Inactiva uno')
            ->assertSee('Inactiva dos')
            ->assertSee('2 actividad(es) inactiva(s)')
            ->assertDontSee('Activa uno')
            ->assertDontSee('Activa dos');

        // Sin actividades inactivas: mensaje de que no hay registros.
        $schedule->activities()->update(['is_active' => true]);
        $this->actingAs($user)->get(route('financial.closing.index', ['anio' => 2026, 'inactivas' => 1]))
            ->assertOk()
            ->assertSee('No hay actividades inactivas')
            ->assertSee('No hay registros disponibles')
            ->assertDontSee('Activa uno');
    }

    public function test_import_option_is_not_shown_in_the_interface(): void
    {
        $user = $this->userWith();

        // Sin cronograma (estado vacío) y con cronograma.
        $this->actingAs($user)->get(route('financial.closing.index'))
            ->assertOk()
            ->assertDontSee('Importar Excel')
            ->assertDontSee(route('financial.closing.import.form'));

        $this->makeActivity([1 => '2027-01-20']);
        foreach ([route('financial.closing.index', ['anio' => 2027]), route('financial.closing.create'), route('financial.closing.settings.index'), route('financial.closing.alerts')] as $url) {
            $this->actingAs($user)->get($url)
                ->assertOk()
                ->assertDontSee('Importar Excel')
                ->assertDontSee(route('financial.closing.import.form'));
        }
    }

    public function test_export_omits_highlighted_cells_note_and_keeps_other_notes(): void
    {
        $user = $this->userWith();
        $activity = $this->makeActivity([1 => '2027-01-20']);
        $activity->schedule->update(['observaciones' => "*Por favor ver comentarios adjuntos de las celdas resaltadas en amarillo.\nNota: las cajas menores deben radicarse con todas las firmas."]);

        $response = $this->actingAs($user)->get(route('financial.closing.export', ['anio' => 2027]));
        $response->assertOk();

        $sheet = IOFactory::load($response->getFile()->getPathname())->getSheetByName('CRONOGRAMA 2027');
        $texts = [];
        foreach ($sheet->getRowIterator() as $row) {
            foreach ($row->getCellIterator() as $cell) {
                $texts[] = (string) $cell->getValue();
            }
        }
        $content = implode("\n", $texts);

        $this->assertStringNotContainsString('Por favor ver comentarios adjuntos', $content);
        $this->assertStringContainsString('Nota: las cajas menores deben radicarse con todas las firmas.', $content);
        $this->assertStringContainsString('Provisiones de ingresos', $content);
        $this->assertSame('Area', $sheet->getCell('A2')->getValue());
    }

    public function test_template_can_be_downloaded(): void
    {
        $response = $this->actingAs($this->userWith())->get(route('financial.closing.template', ['anio' => 2027]));

        $response->assertOk();
        $book = IOFactory::load($response->getFile()->getPathname());
        $this->assertNotNull($book->getSheetByName('CRONOGRAMA 2027'));
        $this->assertNotNull($book->getSheetByName('Instrucciones'));
    }

    // ------------------------------------------------------------------ Registro y edición

    public function test_manual_activity_with_optional_dates_and_multiple_responsibles(): void
    {
        $user = $this->userWith();
        $area = ClosingArea::findOrCreateByName('Contabilidad');
        $angela = User::factory()->create(['name' => 'Angela', 'last_name' => 'Alvarado', 'email' => 'angela@colvanet.com', 'is_active' => true]);
        $katherin = User::factory()->create(['name' => 'Katherin', 'last_name' => 'Baron', 'email' => 'katherin@colvanet.com', 'is_active' => true]);
        // Responsable importado con el mismo nombre del usuario: se reutiliza y queda vinculado.
        $imported = ClosingResponsible::query()->create(['nombre' => 'Katherin Baron', 'is_active' => true]);

        $this->actingAs($user)->get(route('financial.closing.create'))
            ->assertOk()
            ->assertSee('angela@colvanet.com')
            ->assertSee('Angela Alvarado')
            ->assertDontSee('nueva_area', false)
            ->assertDontSee('nuevos_responsables', false);

        $this->actingAs($user)->post(route('financial.closing.store'), [
            'anio' => 2027,
            'seccion' => '',
            'conceptos' => [[
                'id_areas_cierre' => $area->id_areas_cierre,
                'concepto' => 'Conciliaciones Bancarias',
                'usuarios' => [$angela->id, $katherin->id],
                'meses' => [
                    1 => ['fecha' => '2027-02-05'],
                    2 => ['no_aplica' => 1],
                    3 => ['fecha' => '2027-06-10'],
                ],
            ]],
        ])->assertRedirect(route('financial.closing.index', ['anio' => 2027]));

        $activity = ClosingActivity::query()->where('concepto', 'Conciliaciones Bancarias')->with(['responsibles.user', 'deadlines'])->firstOrFail();
        $this->assertEqualsCanonicalizing(['Angela Alvarado', 'Katherin Baron'], $activity->responsibles->pluck('nombre')->all());
        $this->assertEqualsCanonicalizing([$angela->id, $katherin->id], $activity->responsibles->pluck('user_id')->all());
        $this->assertSame($katherin->id, $imported->fresh()->user_id);
        $this->assertSame(2, ClosingResponsible::query()->count());
        $this->assertSame(['angela@colvanet.com'], $activity->responsibles->firstWhere('nombre', 'Angela Alvarado')->alertEmails());
        $this->assertCount(3, $activity->deadlines);
        $byMonth = $activity->deadlinesByMonth();
        $this->assertSame('2027-02-05', $byMonth[1]->fecha_vencimiento->toDateString());
        $this->assertFalse($byMonth[1]->requiere_revision);
        $this->assertTrue($byMonth[2]->no_aplica);
        // Fecha de otro mes: se conserva y se marca para revisión.
        $this->assertSame('2027-06-10', $byMonth[3]->fecha_vencimiento->toDateString());
        $this->assertTrue($byMonth[3]->requiere_revision);

        // Edición: área, concepto y responsables.
        $other = ClosingArea::findOrCreateByName('Impuestos');
        $this->actingAs($user)->put(route('financial.closing.update', $activity), [
            'id_areas_cierre' => $other->id_areas_cierre,
            'concepto' => 'Conciliaciones bancarias mensuales',
            'usuarios' => [$angela->id],
            'meses' => [1 => ['fecha' => '2027-02-08'], 3 => ['fecha' => '2027-06-10', 'validar' => 1]],
        ])->assertRedirect();

        $activity->refresh()->load(['responsibles', 'deadlines']);
        $this->assertSame($other->id_areas_cierre, $activity->id_areas_cierre);
        $this->assertSame('Conciliaciones bancarias mensuales', $activity->concepto);
        $this->assertSame(['Angela Alvarado'], $activity->responsibles->pluck('nombre')->all());
        $this->assertCount(2, $activity->deadlines);
        $this->assertFalse($activity->deadlinesByMonth()[3]->requiere_revision);
        $this->assertSame(2, ClosingResponsible::query()->count());
    }

    public function test_activity_requires_area_concept_and_responsible_and_rejects_inactive_area(): void
    {
        $user = $this->userWith(['closing.view_all', 'closing.create', 'closing.settings']);
        $area = ClosingArea::findOrCreateByName('Antigua');
        $area->update(['is_active' => false]);
        $inactiveUser = User::factory()->create(['is_active' => false]);

        $this->actingAs($user)->post(route('financial.closing.store'), ['anio' => 2027])
            ->assertSessionHasErrors('conceptos');
        $this->actingAs($user)->post(route('financial.closing.store'), ['anio' => 2027, 'conceptos' => [['concepto' => '']]])
            ->assertSessionHasErrors(['conceptos.0.concepto', 'conceptos.0.id_areas_cierre', 'conceptos.0.responsables']);

        $this->actingAs($user)->post(route('financial.closing.store'), [
            'anio' => 2027, 'conceptos' => [['id_areas_cierre' => $area->id_areas_cierre, 'concepto' => 'X', 'usuarios' => [$user->id]]],
        ])->assertSessionHasErrors('conceptos.0.id_areas_cierre');

        // El área solo se elige de la lista: un nombre escrito no crea áreas, aunque tenga permiso de ajustes.
        $this->actingAs($user)->post(route('financial.closing.store'), [
            'anio' => 2027, 'conceptos' => [['nueva_area' => 'Nueva', 'concepto' => 'X', 'usuarios' => [$user->id]]],
        ])->assertSessionHasErrors('conceptos.0.id_areas_cierre');
        $this->assertDatabaseMissing('areas_cierre', ['nombre' => 'Nueva']);

        // Los responsables salen de los usuarios activos; no se aceptan nombres escritos.
        $active = ClosingArea::findOrCreateByName('Vigente');
        $this->actingAs($user)->post(route('financial.closing.store'), [
            'anio' => 2027, 'conceptos' => [['id_areas_cierre' => $active->id_areas_cierre, 'concepto' => 'X', 'nuevos_responsables' => 'Ana']],
        ])->assertSessionHasErrors('conceptos.0.responsables');
        $this->actingAs($user)->post(route('financial.closing.store'), [
            'anio' => 2027, 'conceptos' => [['id_areas_cierre' => $active->id_areas_cierre, 'concepto' => 'X', 'usuarios' => [$inactiveUser->id]]],
        ])->assertSessionHasErrors('conceptos.0.usuarios.0');

        $this->assertSame(0, ClosingActivity::query()->count());
        $this->assertSame(0, ClosingResponsible::query()->count());
    }

    public function test_editing_keeps_responsibles_without_user_until_unchecked(): void
    {
        $user = $this->userWith();
        $activity = $this->makeActivity([1 => '2027-01-20'], ['grupo@colvanet.com']);
        $legacy = $activity->responsibles->first();
        $erica = User::factory()->create(['name' => 'Erica', 'last_name' => 'Paez', 'email' => 'erica@colvanet.com', 'is_active' => true]);
        $outsider = ClosingResponsible::query()->create(['nombre' => 'Otro grupo', 'correos' => 'otro@colvanet.com', 'is_active' => true]);

        // El formulario muestra el responsable sin usuario que ya tenía la actividad.
        $this->actingAs($user)->get(route('financial.closing.edit', $activity))
            ->assertOk()
            ->assertSee($legacy->nombre)
            ->assertSee('sin usuario')
            ->assertDontSee('Otro grupo');

        $base = ['id_areas_cierre' => $activity->id_areas_cierre, 'concepto' => $activity->concepto, 'meses' => [1 => ['fecha' => '2027-01-20']]];

        // Se conserva el responsable existente y se agrega un usuario; un responsable sin usuario ajeno a la actividad se ignora.
        $this->actingAs($user)->put(route('financial.closing.update', $activity), $base + [
            'responsables' => [$legacy->id_responsables_cierre, $outsider->id_responsables_cierre],
            'usuarios' => [$erica->id],
        ])->assertRedirect();
        $this->assertEqualsCanonicalizing([$legacy->nombre, 'Erica Paez'], $activity->fresh()->responsibles->pluck('nombre')->all());

        // Al desmarcarlo se quita.
        $this->actingAs($user)->put(route('financial.closing.update', $activity), $base + ['usuarios' => [$erica->id]])->assertRedirect();
        $this->assertSame(['Erica Paez'], $activity->fresh()->responsibles->pluck('nombre')->all());
    }

    // ------------------------------------------------------------------ Secciones y varios conceptos

    public function test_new_activity_form_offers_sections_and_multiple_concepts(): void
    {
        $user = $this->userWith();
        $schedule = ClosingSchedule::forYear(2027);
        $schedule->activities()->create(['id_areas_cierre' => ClosingArea::findOrCreateByName('Impuestos')->id_areas_cierre, 'seccion' => 'ANEXOS PARA IMPUESTOS', 'concepto' => 'Anexo Cartera', 'orden' => 1, 'is_active' => true]);

        $this->actingAs($user)->get(route('financial.closing.create', ['anio' => 2027]))
            ->assertOk()
            ->assertSee('Nueva sección')
            ->assertSee('Sin sección — actividad general')
            ->assertSee('<option value="ANEXOS PARA IMPUESTOS"', false)
            ->assertSee('Agregar concepto')
            ->assertSee('id="concept-template"', false)
            ->assertSee('name="conceptos[0][concepto]"', false)
            ->assertSee('name="conceptos[__IDX__][concepto]"', false);

        // Desde la sección del cronograma: queda preseleccionada.
        $this->actingAs($user)->get(route('financial.closing.create', ['anio' => 2027, 'seccion' => 'anexos para impuestos']))
            ->assertOk()
            ->assertSee('<option value="ANEXOS PARA IMPUESTOS" selected', false);

        // "Nueva sección" desde el cronograma abre directamente el campo del nombre.
        $this->actingAs($user)->get(route('financial.closing.create', ['anio' => 2027, 'nueva_seccion' => 1]))
            ->assertOk()
            ->assertSee('id="seccion" name="seccion" class="form-select" disabled', false);
    }

    public function test_several_concepts_are_registered_in_one_section_without_duplicating_it(): void
    {
        $user = $this->userWith();
        $tax = ClosingArea::findOrCreateByName('Impuestos');
        $portfolio = ClosingArea::findOrCreateByName('Cartera');
        $angela = User::factory()->create(['name' => 'Angela', 'last_name' => 'Alvarado', 'email' => 'angela@colvanet.com', 'is_active' => true]);
        $erica = User::factory()->create(['name' => 'Erica', 'last_name' => 'Paez', 'email' => 'erica@colvanet.com', 'is_active' => true]);
        $schedule = ClosingSchedule::forYear(2027);
        $general = $schedule->activities()->create(['id_areas_cierre' => $tax->id_areas_cierre, 'concepto' => 'General previa', 'orden' => 1, 'is_active' => true]);

        // Nueva sección con dos conceptos, cada uno con su área, responsables y fechas.
        $this->actingAs($user)->post(route('financial.closing.store'), [
            'anio' => 2027,
            'nueva_seccion' => '  Anexos para   impuestos ',
            'conceptos' => [
                ['id_areas_cierre' => $tax->id_areas_cierre, 'concepto' => 'Anexo Cartera', 'usuarios' => [$angela->id], 'meses' => [1 => ['fecha' => '2027-01-20']]],
                ['id_areas_cierre' => $portfolio->id_areas_cierre, 'concepto' => 'Anexo Proveedores', 'usuarios' => [$erica->id, $angela->id], 'meses' => [2 => ['fecha' => '2027-02-18'], 3 => ['no_aplica' => 1]]],
            ],
        ])->assertRedirect(route('financial.closing.index', ['anio' => 2027]) . '#seccion-anexos-para-impuestos')
            ->assertSessionHas('success', 'Se registraron 2 conceptos en la sección "ANEXOS PARA IMPUESTOS".');

        $cartera = ClosingActivity::query()->where('concepto', 'Anexo Cartera')->with(['responsibles', 'deadlines'])->firstOrFail();
        $proveedores = ClosingActivity::query()->where('concepto', 'Anexo Proveedores')->with(['responsibles', 'deadlines'])->firstOrFail();
        $this->assertSame('ANEXOS PARA IMPUESTOS', $cartera->seccion);
        $this->assertSame('ANEXOS PARA IMPUESTOS', $proveedores->seccion);
        $this->assertSame($portfolio->id_areas_cierre, $proveedores->id_areas_cierre);
        $this->assertSame(['Angela Alvarado'], $cartera->responsibles->pluck('nombre')->all());
        $this->assertEqualsCanonicalizing(['Angela Alvarado', 'Erica Paez'], $proveedores->responsibles->pluck('nombre')->all());
        $this->assertSame([1], $cartera->deadlines->pluck('mes')->all());
        $this->assertSame([2, 3], $proveedores->deadlines->pluck('mes')->all());
        $this->assertSame(2, ClosingResponsible::query()->count());
        $this->assertSame([1, 2, 3], [$general->fresh()->orden, $cartera->orden, $proveedores->orden]);

        // La misma sección escrita de otra forma se reutiliza: no se duplica.
        $this->actingAs($user)->post(route('financial.closing.store'), [
            'anio' => 2027,
            'nueva_seccion' => 'anexos para impuéstos',
            'conceptos' => [['id_areas_cierre' => $tax->id_areas_cierre, 'concepto' => 'Anexo Retenciones', 'usuarios' => [$erica->id]]],
        ])->assertSessionHas('success', fn (string $m) => str_contains($m, 'ya existía'));

        // Elegida de la lista: el concepto queda al final de su sección, antes de lo que sigue.
        $later = $schedule->activities()->create(['id_areas_cierre' => $tax->id_areas_cierre, 'seccion' => 'OTRA', 'concepto' => 'Otra sección', 'orden' => 10, 'is_active' => true]);
        $this->actingAs($user)->post(route('financial.closing.store'), [
            'anio' => 2027,
            'seccion' => 'ANEXOS PARA IMPUESTOS',
            'conceptos' => [['id_areas_cierre' => $tax->id_areas_cierre, 'concepto' => 'Anexo ICA', 'usuarios' => [$angela->id]]],
        ])->assertRedirect();

        $this->assertSame(['ANEXOS PARA IMPUESTOS', 'OTRA'], ClosingActivity::query()->whereNotNull('seccion')->distinct()->orderBy('seccion')->pluck('seccion')->all());
        $this->assertSame(
            ['General previa', 'Anexo Cartera', 'Anexo Proveedores', 'Anexo Retenciones', 'Anexo ICA', 'Otra sección'],
            $schedule->activities()->orderBy('orden')->pluck('concepto')->all()
        );
        $this->assertGreaterThan(ClosingActivity::query()->where('concepto', 'Anexo ICA')->value('orden'), $later->fresh()->orden);

        // Actividad general: sin sección.
        $this->actingAs($user)->post(route('financial.closing.store'), [
            'anio' => 2027,
            'seccion' => '',
            'conceptos' => [['id_areas_cierre' => $tax->id_areas_cierre, 'concepto' => 'General nueva', 'usuarios' => [$angela->id]]],
        ])->assertRedirect(route('financial.closing.index', ['anio' => 2027]))
            ->assertSessionHas('success', 'Actividad "General nueva" registrada correctamente como actividad general.');
        $this->assertNull(ClosingActivity::query()->where('concepto', 'General nueva')->value('seccion'));
    }

    public function test_multiple_concepts_report_errors_by_concept_number_and_save_nothing(): void
    {
        $user = $this->userWith();
        $area = ClosingArea::findOrCreateByName('Impuestos');
        $payload = [
            'anio' => 2027,
            'nueva_seccion' => 'Anexos',
            'conceptos' => [
                ['id_areas_cierre' => $area->id_areas_cierre, 'concepto' => 'Correcto', 'usuarios' => [$user->id]],
                ['id_areas_cierre' => $area->id_areas_cierre, 'concepto' => ''],
            ],
        ];

        // El formulario vuelve con las dos tarjetas, la sección escrita y el error en la tarjeta correspondiente.
        $this->actingAs($user)->from(route('financial.closing.create'))->followingRedirects()
            ->post(route('financial.closing.store'), $payload)
            ->assertOk()
            ->assertSee('name="conceptos[1][concepto]"', false)
            ->assertSee('>Correcto</textarea>', false)
            ->assertSee('value="Anexos"', false)
            ->assertSee('Concepto 2: el concepto de la actividad es obligatorio.')
            ->assertSee('Concepto 2: selecciona al menos un responsable de la lista de usuarios.');

        $this->actingAs($user)->from(route('financial.closing.create'))->post(route('financial.closing.store'), $payload)
            ->assertRedirect(route('financial.closing.create'))
            ->assertSessionHasErrors([
                'conceptos.1.concepto' => 'Concepto 2: el concepto de la actividad es obligatorio.',
                'conceptos.1.responsables' => 'Concepto 2: selecciona al menos un responsable de la lista de usuarios.',
            ])
            ->assertSessionDoesntHaveErrors(['conceptos.0.concepto', 'conceptos.0.responsables']);

        $this->assertSame(0, ClosingActivity::query()->count());

        // Sección obligatoria (Ajustes → Campos): no se permite sin sección.
        ClosingField::system('seccion')->update(['obligatorio' => true]);
        $this->actingAs($user)->post(route('financial.closing.store'), [
            'anio' => 2027,
            'seccion' => '',
            'conceptos' => [['id_areas_cierre' => $area->id_areas_cierre, 'concepto' => 'X', 'usuarios' => [$user->id]]],
        ])->assertSessionHasErrors('seccion');
        $this->assertSame(0, ClosingActivity::query()->count());
    }

    public function test_schedule_groups_concepts_by_section_with_button_to_add_more(): void
    {
        $user = $this->userWith();
        $schedule = ClosingSchedule::forYear(2027);
        $area = ClosingArea::findOrCreateByName('Impuestos')->id_areas_cierre;
        // Orden intercalado: la sección no debe repetirse y las generales van primero.
        foreach ([['General A', null], ['Anexo X', 'ANEXOS PARA IMPUESTOS'], ['General B', null], ['Anexo Y', 'ANEXOS PARA IMPUESTOS']] as $i => [$concept, $section]) {
            $schedule->activities()->create(['id_areas_cierre' => $area, 'seccion' => $section, 'concepto' => $concept, 'orden' => $i + 1, 'is_active' => true]);
        }

        $html = $this->actingAs($user)->get(route('financial.closing.index', ['anio' => 2027]))
            ->assertOk()
            ->assertSee('Actividades generales (sin sección)')
            ->assertSee('Agregar actividad general')
            ->assertSee('2 conceptos')
            ->assertSee(route('financial.closing.create', ['anio' => 2027, 'seccion' => 'ANEXOS PARA IMPUESTOS']))
            ->assertSee(route('financial.closing.create', ['anio' => 2027, 'nueva_seccion' => 1]))
            ->assertSeeInOrder(['General A', 'General B', 'ANEXOS PARA IMPUESTOS', 'Anexo X', 'Anexo Y'])
            ->getContent();

        $this->assertSame(1, substr_count($html, 'id="seccion-anexos-para-impuestos"'));
        $this->assertSame(1, substr_count($html, 'id="seccion-general"'));

        // Sin permiso de registro no aparecen los botones.
        $this->actingAs($this->userWith(['closing.view_all']))->get(route('financial.closing.index', ['anio' => 2027]))
            ->assertOk()
            ->assertDontSee('Agregar concepto')
            ->assertDontSee('Nueva sección');

        // La exportación usa el mismo orden: una sola fila de título por sección, después de las generales.
        $path = tempnam(sys_get_temp_dir(), 'closing_test_');
        file_put_contents($path, $this->actingAs($user)->get(route('financial.closing.export', ['anio' => 2027]))->streamedContent());
        $rows = IOFactory::load($path)->getActiveSheet()->toArray();
        @unlink($path);

        $titles = array_keys(array_filter($rows, fn ($row) => ($row[0] ?? null) === 'ANEXOS PARA IMPUESTOS'));
        $this->assertCount(1, $titles);
        $concepts = array_filter(array_map(fn ($row) => $row[2] ?? null, $rows), fn ($c) => in_array($c, ['General A', 'General B', 'Anexo X', 'Anexo Y'], true));
        $this->assertSame(['General A', 'General B', 'Anexo X', 'Anexo Y'], array_values($concepts));
        $this->assertGreaterThan(array_search('General B', $concepts, true), $titles[0]);
        $this->assertLessThan(array_search('Anexo X', $concepts, true), $titles[0]);
    }

    public function test_editing_can_move_a_concept_to_another_section(): void
    {
        $user = $this->userWith();
        $schedule = ClosingSchedule::forYear(2027);
        $area = ClosingArea::findOrCreateByName('Impuestos')->id_areas_cierre;
        $responsible = ClosingResponsible::query()->create(['nombre' => 'Grupo', 'correos' => 'grupo@colvanet.com', 'is_active' => true]);
        $make = function (string $concept, ?string $section, int $order) use ($schedule, $area, $responsible) {
            $activity = $schedule->activities()->create(['id_areas_cierre' => $area, 'seccion' => $section, 'concepto' => $concept, 'orden' => $order, 'is_active' => true]);
            $activity->responsibles()->sync([$responsible->id_responsables_cierre]);

            return $activity;
        };
        $general = $make('General', null, 1);
        $make('Anexo X', 'ANEXOS', 2);
        $make('Otra', 'OTRA', 3);

        $this->actingAs($user)->get(route('financial.closing.edit', $general))
            ->assertOk()
            ->assertSee('Nueva sección')
            ->assertDontSee('id="concept-template"', false)
            ->assertSee('name="concepto"', false);

        $this->actingAs($user)->put(route('financial.closing.update', $general), [
            'seccion' => 'anexos',
            'id_areas_cierre' => $area,
            'concepto' => 'General',
            'responsables' => [$responsible->id_responsables_cierre],
        ])->assertRedirect(route('financial.closing.index', ['anio' => 2027]) . '#seccion-anexos');

        $this->assertSame('ANEXOS', $general->fresh()->seccion);
        $this->assertSame(['Anexo X', 'General', 'Otra'], $schedule->activities()->orderBy('orden')->pluck('concepto')->all());

        // Y volver a general.
        $this->actingAs($user)->put(route('financial.closing.update', $general), [
            'seccion' => '',
            'id_areas_cierre' => $area,
            'concepto' => 'General',
            'responsables' => [$responsible->id_responsables_cierre],
        ])->assertRedirect(route('financial.closing.index', ['anio' => 2027]));
        $this->assertNull($general->fresh()->seccion);
    }

    public function test_inline_cell_edit_saves_date_and_recalculates_pending_alerts(): void
    {
        $user = $this->userWith();
        $activity = $this->makeActivity([3 => '2027-03-26']);
        $deadline = $activity->deadlinesByMonth()[3];

        $this->assertSame(3, $deadline->alerts()->scheduled()->count());
        $this->assertSame('2027-03-21', $deadline->alerts()->where('tipo', 'previa')->first()->fecha_programada->toDateString());
        $this->assertSame('2027-03-25', $deadline->alerts()->where('tipo', 'previa_1')->first()->fecha_programada->toDateString());

        $this->actingAs($user)
            ->patchJson(route('financial.closing.cell', [$activity, 3]), ['fecha' => '2027-04-02', 'observaciones' => 'Antes de las 12 m.'])
            ->assertOk()
            ->assertJsonStructure(['message', 'html', 'warning'])
            ->assertJsonPath('warning', false);

        $deadline->refresh();
        $this->assertSame('2027-04-02', $deadline->fecha_vencimiento->toDateString());
        $this->assertSame('Antes de las 12 m.', $deadline->observaciones);
        $this->assertSame(3, $deadline->alerts()->count());
        $this->assertSame('2027-03-28', $deadline->alerts()->where('tipo', 'previa')->first()->fecha_programada->toDateString());
        $this->assertSame('2027-04-01', $deadline->alerts()->where('tipo', 'previa_1')->first()->fecha_programada->toDateString());
        $this->assertSame('2027-04-02', $deadline->alerts()->where('tipo', 'vencimiento')->first()->fecha_programada->toDateString());

        // Una fecha de otro año se guarda sin modificarla, marcada para revisión.
        $this->actingAs($user)->patchJson(route('financial.closing.cell', [$activity, 3]), ['fecha' => '2028-03-26'])
            ->assertOk()->assertJsonPath('warning', true);
        $this->assertSame('2028-03-26', $deadline->fresh()->fecha_vencimiento->toDateString());

        // N/A cancela las alertas pendientes.
        $this->actingAs($user)->patchJson(route('financial.closing.cell', [$activity, 3]), ['no_aplica' => true])->assertOk();
        $this->assertTrue($deadline->fresh()->no_aplica);
        $this->assertSame(0, $deadline->alerts()->scheduled()->count());

        // Celda nueva desde la tabla y celda vaciada.
        $this->actingAs($user)->patchJson(route('financial.closing.cell', [$activity, 5]), ['fecha' => '2027-05-25'])->assertOk();
        $this->assertSame('2027-05-25', $activity->deadlines()->where('mes', 5)->first()->fecha_vencimiento->toDateString());
        $this->actingAs($user)->patchJson(route('financial.closing.cell', [$activity, 5]), [])->assertOk();
        $this->assertNull($activity->deadlines()->where('mes', 5)->first());
    }

    public function test_status_permission_only_allows_changing_status(): void
    {
        $user = $this->userWith(['closing.view_all', 'closing.status']);
        $activity = $this->makeActivity([3 => '2027-03-26']);
        $deadline = $activity->deadlinesByMonth()[3];

        $this->actingAs($user)->patchJson(route('financial.closing.cell', [$activity, 3]), ['fecha' => '2027-03-30', 'id_estados_cierre' => ClosingStatus::pendingId()])
            ->assertForbidden();

        $this->actingAs($user)->patchJson(route('financial.closing.cell', [$activity, 3]), [
            'fecha' => '2027-03-26',
            'id_estados_cierre' => ClosingStatus::completedId(),
        ])->assertOk();

        $deadline->refresh();
        $this->assertSame(ClosingStatus::completedId(), $deadline->id_estados_cierre);
        $this->assertSame($user->id, $deadline->completado_por);
        $this->assertNotNull($deadline->fecha_cumplimiento);
        $this->assertSame(0, $deadline->alerts()->scheduled()->count());
    }

    public function test_status_is_managed_per_month(): void
    {
        $user = $this->userWith();
        $activity = $this->makeActivity([1 => '2027-01-23', 2 => '2027-02-24']);
        $inProgress = ClosingStatus::byKey(ClosingStatus::IN_PROGRESS);

        $this->actingAs($user)->patchJson(route('financial.closing.cell', [$activity, 1]), ['fecha' => '2027-01-23', 'id_estados_cierre' => ClosingStatus::completedId()])->assertOk();
        $this->actingAs($user)->patchJson(route('financial.closing.cell', [$activity, 2]), ['fecha' => '2027-02-24', 'id_estados_cierre' => $inProgress->id_estados_cierre])->assertOk();

        $byMonth = $activity->fresh()->deadlinesByMonth();
        $this->assertSame('completado', $byMonth[1]->indicator()['key']);
        $this->assertSame('En proceso', $byMonth[2]->indicator()['label']);
    }

    public function test_toggle_deactivates_activity_and_cancels_alerts(): void
    {
        $activity = $this->makeActivity([3 => '2027-03-26']);

        $this->actingAs($this->userWith())->post(route('financial.closing.toggle', $activity))->assertRedirect();

        $this->assertFalse($activity->fresh()->is_active);
        $this->assertSame(0, ClosingAlert::query()->scheduled()->count());
    }

    // ------------------------------------------------------------------ Alertas

    public function test_alerts_are_sent_five_days_before_and_on_due_date_without_duplicates(): void
    {
        Mail::fake();
        $activity = $this->makeActivity([3 => '2027-03-26', 4 => 'N/A'], ['dugar@colvanet.com', 'john@colvanet.com']);
        $service = app(ClosingAlertService::class);

        $this->travelTo('2027-03-20 07:00:00');
        $this->assertSame(0, $service->run()['sent']);

        $this->travelTo('2027-03-21 07:00:00');
        $this->assertSame(1, $service->run()['sent']);
        Mail::assertSent(ClosingDeadlineAlertMail::class, fn ($mail) => $mail->hasTo('dugar@colvanet.com')
            && $mail->hasTo('john@colvanet.com')
            && $mail->cc === []
            && $mail->type === ClosingAlert::TYPE_BEFORE
            && $mail->daysLeft === 5);

        // Ejecutarlo otra vez el mismo día no reenvía; faltando 4, 3 y 2 días no se envía nada.
        $this->assertSame(0, $service->run()['sent']);
        foreach (['2027-03-22', '2027-03-23', '2027-03-24'] as $day) {
            $this->travelTo("{$day} 07:00:00");
            $this->assertSame(0, $service->run()['sent'], $day);
        }

        // Falta 1 día.
        $this->travelTo('2027-03-25 07:00:00');
        $this->assertSame(1, $service->run()['sent']);
        $this->assertSame(0, $service->run()['sent']);
        Mail::assertSent(ClosingDeadlineAlertMail::class, fn ($mail) => $mail->type === ClosingAlert::TYPE_DAY_BEFORE && $mail->daysLeft === 1
            && $mail->hasTo('dugar@colvanet.com') && $mail->hasTo('john@colvanet.com'));

        // Vence hoy.
        $this->travelTo('2027-03-26 07:00:00');
        $this->assertSame(1, $service->run()['sent']);
        $this->assertSame(0, $service->run()['sent']);
        Mail::assertSent(ClosingDeadlineAlertMail::class, fn ($mail) => $mail->type === ClosingAlert::TYPE_DUE);

        // Después del vencimiento no se envía nada más.
        $this->travelTo('2027-03-27 07:00:00');
        $this->assertSame(0, $service->run()['sent']);
        Mail::assertSent(ClosingDeadlineAlertMail::class, 3);

        $this->assertSame(3, ClosingAlert::query()->where('estado', ClosingAlert::STATUS_SENT)->count());
        $alert = ClosingAlert::query()->where('tipo', 'vencimiento')->first();
        $this->assertCount(2, $alert->destinatarios);
        $this->assertNotNull($alert->enviado_at);

        // El mes N/A nunca generó alertas.
        $this->assertSame(0, $activity->deadlinesByMonth()[4]->alerts()->count());
    }

    public function test_changing_back_to_a_date_already_notified_does_not_resend(): void
    {
        Mail::fake();
        $activity = $this->makeActivity([3 => '2027-03-26']);
        $deadline = $activity->deadlinesByMonth()[3];
        $service = app(ClosingAlertService::class);

        $this->travelTo('2027-03-21 07:00:00');
        $service->run();
        $deadline->update(['fecha_vencimiento' => '2027-03-27']);
        $deadline->update(['fecha_vencimiento' => '2027-03-26']);
        $service->run();

        // Solo un correo: el recordatorio de la fecha 26 ya se había enviado.
        Mail::assertSent(ClosingDeadlineAlertMail::class, 1);
        $this->assertSame(1, $deadline->alerts()->where('tipo', 'vencimiento')->scheduled()->whereDate('fecha_vencimiento', '2027-03-26')->count());
        $this->assertSame(0, $deadline->alerts()->scheduled()->whereDate('fecha_vencimiento', '2027-03-27')->count());
        $this->assertSame(1, $deadline->alerts()->where('tipo', 'previa')->where('estado', ClosingAlert::STATUS_SENT)->whereDate('fecha_vencimiento', '2027-03-26')->count());
    }

    public function test_date_registered_late_does_not_send_reminders_on_other_days(): void
    {
        Mail::fake();
        // Registrada faltando 2 días: el aviso de 5 días ya no aplica y no se envía tarde.
        $this->travelTo('2027-03-24 06:00:00');
        $deadline = $this->makeActivity([3 => '2027-03-26'])->deadlinesByMonth()[3];
        $this->assertEqualsCanonicalizing([ClosingAlert::TYPE_DAY_BEFORE, ClosingAlert::TYPE_DUE], $deadline->alerts()->pluck('tipo')->all());

        $this->assertSame(0, app(ClosingAlertService::class)->run()['sent']);
        Mail::assertNothingSent();

        $this->travelTo('2027-03-25 07:00:00');
        $this->assertSame(1, app(ClosingAlertService::class)->run()['sent']);
        Mail::assertSent(ClosingDeadlineAlertMail::class, fn ($mail) => $mail->daysLeft === 1);
        Mail::assertSent(ClosingDeadlineAlertMail::class, 1);
    }

    public function test_missed_alert_is_not_sent_late_and_older_dates_get_the_one_day_alert(): void
    {
        Mail::fake();
        $deadline = $this->makeActivity([3 => '2027-03-26'])->deadlinesByMonth()[3];

        // Fecha registrada antes de existir "Falta 1 día": solo tenía previa (con la regla anterior, para hoy) y vencimiento.
        $deadline->alerts()->where('tipo', ClosingAlert::TYPE_DAY_BEFORE)->delete();
        $deadline->alerts()->where('tipo', ClosingAlert::TYPE_BEFORE)->update(['fecha_programada' => '2027-03-23']);

        // El proceso no corrió el 21: el 23 la alerta de 5 días queda omitida, no se envía.
        $this->travelTo('2027-03-23 07:00:00');
        $stats = app(ClosingAlertService::class)->run();
        $this->assertSame([0, 1], [$stats['sent'], $stats['skipped']]);
        $before = $deadline->alerts()->where('tipo', ClosingAlert::TYPE_BEFORE)->first();
        $this->assertSame(ClosingAlert::STATUS_SKIPPED, $before->estado);
        $this->assertStringContainsString('21/03/2027', $before->mensaje_error);

        // El envío diario completó la alerta de 1 día y la envía en su día.
        $this->assertSame(1, $deadline->alerts()->where('tipo', ClosingAlert::TYPE_DAY_BEFORE)->scheduled()->count());
        $this->travelTo('2027-03-25 07:00:00');
        $this->assertSame(1, app(ClosingAlertService::class)->run()['sent']);
        Mail::assertSent(ClosingDeadlineAlertMail::class, 1);
    }

    public function test_mail_errors_are_recorded_and_retried(): void
    {
        $this->makeActivity([3 => '2027-03-26']);
        $this->travelTo('2027-03-21 07:00:00');

        // Transporte que falla como un servidor SMTP caído.
        Mail::extend('caido', fn () => new class extends \Symfony\Component\Mailer\Transport\AbstractTransport {
            protected function doSend(\Symfony\Component\Mailer\SentMessage $message): void
            {
                throw new \Symfony\Component\Mailer\Exception\TransportException('SMTP no disponible');
            }

            public function __toString(): string
            {
                return 'caido://';
            }
        });
        config(['mail.mailers.caido' => ['transport' => 'caido'], 'mail.default' => 'caido']);
        $stats = app(ClosingAlertService::class)->run();

        $this->assertSame(1, $stats['errors']);
        $alert = ClosingAlert::query()->where('tipo', 'previa')->first();
        $this->assertSame(ClosingAlert::STATUS_ERROR, $alert->estado);
        $this->assertSame('SMTP no disponible', $alert->mensaje_error);
        $this->assertSame(1, $alert->intentos);

        // Reintento el mismo día (p. ej. "Ejecutar ahora"): se envía.
        Mail::fake();
        $this->travelTo('2027-03-21 10:00:00');
        $this->assertSame(1, app(ClosingAlertService::class)->run()['sent']);
        $this->assertSame(ClosingAlert::STATUS_SENT, $alert->fresh()->estado);

        // Si falla el día de "Falta 1 día" y no se reintenta ese día, al siguiente no se envía tarde.
        ClosingAlert::query()->where('tipo', ClosingAlert::TYPE_DAY_BEFORE)
            ->update(['estado' => ClosingAlert::STATUS_ERROR, 'mensaje_error' => 'SMTP no disponible', 'intentos' => 1]);
        Mail::fake();
        $this->travelTo('2027-03-26 07:00:00');
        $this->assertSame(1, app(ClosingAlertService::class)->run()['sent']);
        Mail::assertSent(ClosingDeadlineAlertMail::class, fn ($mail) => $mail->type === ClosingAlert::TYPE_DUE);
        Mail::assertSent(ClosingDeadlineAlertMail::class, 1);
        $dayBefore = ClosingAlert::query()->where('tipo', ClosingAlert::TYPE_DAY_BEFORE)->first();
        $this->assertSame(ClosingAlert::STATUS_SKIPPED, $dayBefore->estado);
        $this->assertStringContainsString('SMTP no disponible', $dayBefore->mensaje_error);
    }

    public function test_responsibles_without_email_are_recorded(): void
    {
        Mail::fake();
        $activity = $this->makeActivity([3 => '2027-03-26'], []);
        $activity->responsibles()->sync([ClosingResponsible::query()->create(['nombre' => 'Todas las Areas', 'is_active' => true])->id_responsables_cierre]);

        $this->travelTo('2027-03-21 07:00:00');
        $stats = app(ClosingAlertService::class)->run();

        $this->assertSame(1, $stats['without_recipients']);
        Mail::assertNothingSent();
        $this->assertStringContainsString('Todas las Areas', ClosingAlert::query()->where('estado', 'sin_destinatarios')->value('mensaje_error'));
    }

    public function test_linked_user_email_is_used_when_no_email_configured(): void
    {
        $user = User::factory()->create(['name' => 'Katherin', 'last_name' => 'Baron', 'email' => 'katherin.baron@colvanet.com', 'is_active' => true]);

        $responsible = ClosingResponsible::findOrCreateByName('Katherin Baron');

        $this->assertSame($user->id, $responsible->user_id);
        $this->assertSame(['katherin.baron@colvanet.com'], $responsible->load('user')->alertEmails());

        // Los correos adicionales se suman al del usuario.
        $responsible->update(['correos' => 'otro@colvanet.com; tercero@colvanet.com; Katherin.Baron@colvanet.com']);
        $this->assertSame(['katherin.baron@colvanet.com', 'otro@colvanet.com', 'tercero@colvanet.com'], $responsible->fresh()->alertEmails());

        // Usuario inactivo: solo los correos adicionales.
        $user->update(['is_active' => false]);
        $responsible->update(['correos' => 'otro@colvanet.com']);
        $this->assertSame(['otro@colvanet.com'], $responsible->fresh()->alertEmails());
    }

    public function test_command_sends_alerts(): void
    {
        Mail::fake();
        $this->makeActivity([3 => '2027-03-26']);

        $this->artisan('cierre:enviar-alertas', ['--fecha' => '2027-03-26'])
            ->expectsOutputToContain('Enviadas: 1')
            ->assertSuccessful();

        Mail::assertSent(ClosingDeadlineAlertMail::class, 1);
    }

    public function test_alert_history_page_lists_alerts(): void
    {
        $this->makeActivity([3 => '2027-03-26']);

        $this->actingAs($this->userWith(['closing.view_all', 'closing.alerts']))
            ->get(route('financial.closing.alerts'))
            ->assertOk()
            ->assertSee('Provisiones de ingresos')
            ->assertSee('Programada');
    }

    public function test_scheduled_alerts_show_current_recipients_and_sent_alerts_keep_real_ones(): void
    {
        Mail::fake();
        $activity = $this->makeActivity([3 => '2027-03-26'], ['dugar@colvanet.com']);
        $user = $this->userWith(['closing.view_all', 'closing.alerts']);
        $page = fn () => $this->actingAs($user)->get(route('financial.closing.alerts'))->assertOk();

        // Programadas: los responsables y correos se ven desde el inicio.
        $page()->assertSee('dugar@colvanet.com')->assertSee('Responsable 0')->assertDontSee('Se definen al enviar');

        // Cambiar el correo y agregar un responsable (uno sin correo) se refleja de inmediato.
        $first = $activity->responsibles->first();
        $first->update(['correos' => 'nuevo@colvanet.com']);
        $second = ClosingResponsible::query()->create(['nombre' => 'Responsable Nuevo', 'correos' => 'otro@colvanet.com', 'is_active' => true]);
        $third = ClosingResponsible::query()->create(['nombre' => 'Sin Correo', 'is_active' => true]);
        $activity->responsibles()->sync([$first->id_responsables_cierre, $second->id_responsables_cierre, $third->id_responsables_cierre]);

        $page()->assertSee('nuevo@colvanet.com')->assertSee('otro@colvanet.com')
            ->assertSee('Sin correo: Sin Correo')->assertDontSee('dugar@colvanet.com');

        // La búsqueda por correo encuentra las alertas programadas.
        $this->actingAs($user)->get(route('financial.closing.alerts', ['search' => 'otro@colvanet']))
            ->assertOk()->assertSee('Provisiones de ingresos');

        // Quitar responsables también se refleja.
        $activity->responsibles()->sync([$third->id_responsables_cierre]);
        $page()->assertSee('Sin responsables con correo')->assertDontSee('otro@colvanet.com');

        // Al enviar, la alerta conserva los destinatarios reales aunque luego cambien.
        $activity->responsibles()->sync([$first->id_responsables_cierre]);
        $this->travelTo('2027-03-21 07:00:00');
        $this->assertSame(1, app(ClosingAlertService::class)->run()['sent']);
        $first->update(['correos' => 'cambiado@colvanet.com']);

        $sent = ClosingAlert::query()->where('estado', ClosingAlert::STATUS_SENT)->first();
        $this->assertSame(['nuevo@colvanet.com'], $sent->recipientEmails());
        $this->assertSame(['nuevo@colvanet.com'], array_column($sent->displayRecipients()['recipients'], 'email'));

        $pending = ClosingAlert::query()->scheduled()->first();
        $this->assertSame(['cambiado@colvanet.com'], array_column($pending->displayRecipients()['recipients'], 'email'));
    }

    // ------------------------------------------------------------------ Ajustes

    public function test_settings_tabs_render(): void
    {
        $user = $this->userWith();
        $this->makeActivity([3 => '2027-03-26']);

        foreach (array_keys(\App\Http\Controllers\ClosingScheduleSettingsController::TABS) as $tab) {
            $this->actingAs($user)->get(route('financial.closing.settings.index', ['tab' => $tab]))->assertOk();
        }
    }

    public function test_alert_settings_are_not_configurable_and_alerts_are_active_by_default(): void
    {
        $user = $this->userWith();
        $deadline = $this->makeActivity([3 => '2027-03-26'])->deadlinesByMonth()[3];

        // Ajustes ya no tiene la sección Alertas ni la acción para guardarla.
        $this->assertArrayNotHasKey('alertas', \App\Http\Controllers\ClosingScheduleSettingsController::TABS);
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('financial.closing.settings.alerts.update'));
        $this->actingAs($user)->get(route('financial.closing.settings.index'))
            ->assertOk()
            ->assertDontSee('tab=alertas', false)
            ->assertDontSee('Alertas activas')
            ->assertDontSee('destinatarios_copia', false);
        $this->actingAs($user)->get(route('financial.closing.settings.index', ['tab' => 'alertas']))
            ->assertOk()
            ->assertSee('Años');
        $this->actingAs($user)->put('/financiera/cronograma-cierre/ajustes/alertas', ['dias_anticipacion' => 3])
            ->assertNotFound();

        // Sin configurar nada: faltan 5 días, falta 1 día y vence hoy.
        $alerts = $deadline->alerts()->scheduled()->get()->keyBy('tipo');
        $this->assertSame(5, ClosingAlert::DAYS_BEFORE);
        $this->assertSame('2027-03-21', $alerts[ClosingAlert::TYPE_BEFORE]->fecha_programada->toDateString());
        $this->assertSame('2027-03-25', $alerts[ClosingAlert::TYPE_DAY_BEFORE]->fecha_programada->toDateString());
        $this->assertSame('2027-03-26', $alerts[ClosingAlert::TYPE_DUE]->fecha_programada->toDateString());

        // El historial informa la regla fija.
        $this->actingAs($user)->get(route('financial.closing.alerts'))
            ->assertOk()
            ->assertSee('7:00 a. m. (hora Colombia)')
            ->assertSeeInOrder(['faltan 5 días', 'falta 1 día', 'vence hoy'], false)
            ->assertDontSee('desactivadas');
    }

    public function test_alerts_run_daily_at_seven_bogota_time(): void
    {
        $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($e) => str_contains($e->command ?? '', 'cierre:enviar-alertas'));

        $this->assertNotNull($event);
        $this->assertSame('0 7 * * *', $event->expression);
        $this->assertSame('America/Bogota', $event->timezone);
    }

    public function test_areas_and_responsibles_can_be_managed(): void
    {
        $user = $this->userWith();

        $this->actingAs($user)->post(route('financial.closing.settings.areas.store'), ['nombre' => 'Tesorería'])->assertRedirect();
        $area = ClosingArea::query()->where('nombre', 'Tesorería')->firstOrFail();
        $this->actingAs($user)->post(route('financial.closing.settings.areas.store'), ['nombre' => 'tesoreria'])->assertSessionHasErrors('nombre');
        $this->actingAs($user)->put(route('financial.closing.settings.areas.update', $area), ['nombre' => 'Tesorería central'])->assertRedirect();
        $this->actingAs($user)->post(route('financial.closing.settings.areas.toggle', $area))->assertRedirect();
        $this->assertFalse($area->fresh()->is_active);
        $this->assertSame('Tesorería central', $area->fresh()->nombre);

        // Responsables: se eligen de los usuarios de ColvaOne; nombre y correo salen del usuario.
        $erica = User::factory()->create(['name' => 'Erica', 'last_name' => 'Paez', 'email' => 'erica@colvanet.com', 'is_active' => true]);
        $this->actingAs($user)->get(route('financial.closing.settings.index', ['tab' => 'responsables']))
            ->assertOk()
            ->assertSee('Erica Paez — erica@colvanet.com')
            ->assertDontSee('name="nombre"', false);

        $this->actingAs($user)->post(route('financial.closing.settings.responsibles.store'), [])->assertSessionHasErrors('user_id');
        $this->actingAs($user)->post(route('financial.closing.settings.responsibles.store'), ['user_id' => $erica->id])->assertRedirect();
        $responsible = ClosingResponsible::query()->where('user_id', $erica->id)->firstOrFail();
        $this->assertSame('Erica Paez', $responsible->nombre);
        $this->assertSame(['erica@colvanet.com'], $responsible->alertEmails());
        $this->actingAs($user)->post(route('financial.closing.settings.responsibles.store'), ['user_id' => $erica->id])->assertSessionHasErrors('user_id');

        $this->actingAs($user)->put(route('financial.closing.settings.responsibles.update', $responsible), ['user_id' => $erica->id, 'correos' => 'malo'])
            ->assertSessionHasErrors('correos');

        // Un responsable sin usuario (p. ej. importado) se vincula: toma nombre y correo del usuario.
        $imported = ClosingResponsible::query()->create(['nombre' => 'Dugar', 'is_active' => true]);
        $dugar = User::factory()->create(['name' => 'Dugar', 'last_name' => 'Burgos', 'email' => 'dugar@colvanet.com', 'is_active' => true]);
        $this->actingAs($user)->put(route('financial.closing.settings.responsibles.update', $imported), ['user_id' => $dugar->id, 'correos' => 'copia@colvanet.com'])->assertRedirect();
        $imported->refresh();
        $this->assertSame('Dugar Burgos', $imported->nombre);
        $this->assertSame(['dugar@colvanet.com', 'copia@colvanet.com'], $imported->alertEmails());
        $this->assertSame(['Dugar'], $imported->aliases()->pluck('nombre')->all());

        // Un usuario no puede quedar vinculado a dos responsables.
        $this->actingAs($user)->put(route('financial.closing.settings.responsibles.update', $imported), ['user_id' => $erica->id])->assertSessionHasErrors('user_id');

        $this->actingAs($user)->post(route('financial.closing.settings.responsibles.toggle', $responsible))->assertRedirect();
        $this->assertFalse($responsible->fresh()->is_active);
    }

    public function test_responsibles_can_be_merged_and_reimport_uses_the_alias(): void
    {
        Mail::fake();
        $user = $this->userWith();
        $this->actingAs($user)->post(route('financial.closing.import'), ['archivo' => $this->fixtureFile()]);

        $source = ClosingResponsible::query()->where('nombre', 'Dugar Burgos')->firstOrFail();
        $source->update(['correos' => 'dugar@colvanet.com']);
        $linked = User::factory()->create(['email' => 'dburgos@colvanet.com']);
        $target = ClosingResponsible::query()->create(['nombre' => 'Dugar Burgos Rojas', 'user_id' => $linked->id, 'is_active' => true]);
        $activity = ClosingActivity::query()->where('concepto', 'Provisiones de ingresos')->firstOrFail();
        $deadlines = $activity->deadlines()->count();

        $this->actingAs($user)
            ->post(route('financial.closing.settings.responsibles.merge'), ['origen' => [$source->id_responsables_cierre], 'destino' => [$target->id_responsables_cierre]])
            ->assertRedirect(route('financial.closing.settings.index', ['tab' => 'responsables']))
            ->assertSessionHas('success');

        // La actividad pasa al destino, las fechas no cambian y el origen se elimina dejando su nombre como alias.
        $this->assertSame(['Dugar Burgos Rojas'], $activity->fresh()->responsibles->pluck('nombre')->all());
        $this->assertSame($deadlines, $activity->deadlines()->count());
        $this->assertModelMissing($source);
        $this->assertDatabaseHas('alias_responsables_cierre', ['nombre' => 'Dugar Burgos', 'id_responsables_cierre' => $target->id_responsables_cierre]);

        // El destino conserva su usuario y suma los correos del reemplazado.
        $this->assertSame($linked->id, $target->fresh()->user_id);
        $this->assertSame(['dburgos@colvanet.com', 'dugar@colvanet.com'], $target->fresh()->alertEmails());

        // Reimportar el Excel sin corregir no recrea el nombre ni duplica la actividad.
        $this->actingAs($user)
            ->post(route('financial.closing.import'), ['archivo' => $this->fixtureFile()])
            ->assertSessionHas('import_report', fn ($r) => $r['created'] === 0 && $r['unchanged'] === 6 && $r['new_responsibles'] === 0);
        $this->assertDatabaseMissing('responsables_cierre', ['nombre' => 'Dugar Burgos']);
        $this->assertSame(['Dugar Burgos Rojas'], $activity->fresh()->responsibles->pluck('nombre')->all());

        // La pantalla de Ajustes muestra el alias.
        $this->actingAs($user)->get(route('financial.closing.settings.index', ['tab' => 'responsables']))
            ->assertOk()
            ->assertSee('Fusionar o reemplazar responsables')
            ->assertSee('Nombres anteriores:');
    }

    public function test_a_combined_name_can_be_split_into_several_responsibles(): void
    {
        $user = $this->userWith();
        $activity = $this->makeActivity([1 => '2027-01-20']);
        $combined = $activity->responsibles->first();
        $combined->update(['nombre' => 'Erica Paez Katherin Baron']);
        $erica = ClosingResponsible::query()->create(['nombre' => 'Erica Paez', 'correos' => 'erica@colvanet.com', 'is_active' => true]);
        $katherin = ClosingResponsible::query()->create(['nombre' => 'Katherin Baron', 'correos' => 'katherin@colvanet.com', 'is_active' => true]);
        $other = $this->makeActivity([2 => '2027-02-20'], ['otro@colvanet.com']);
        $other->responsibles()->attach($erica->id_responsables_cierre);

        $this->actingAs($user)->post(route('financial.closing.settings.responsibles.merge'), [
            'origen' => [$combined->id_responsables_cierre],
            'destino' => [$erica->id_responsables_cierre, $katherin->id_responsables_cierre],
        ])->assertRedirect();

        $this->assertEqualsCanonicalizing(['Erica Paez', 'Katherin Baron'], $activity->fresh()->responsibles->pluck('nombre')->all());
        $this->assertModelMissing($combined);
        // Con varios destinos no se mezclan correos.
        $this->assertSame(['erica@colvanet.com'], $erica->fresh()->alertEmails());
        $this->assertSame(['katherin@colvanet.com'], $katherin->fresh()->alertEmails());

        // El alias se traduce a ambas personas al importar o al escribir el nombre en el formulario.
        $this->assertSame(['Erica Paez', 'Katherin Baron', 'Yenifer Beltran'], ClosingResponsible::nameResolver()(['Erica Paez Katherin Baron', 'Yenifer Beltran', 'erica paez']));

        // Quitar un alias deja de traducir ese nombre.
        $alias = ClosingResponsibleAlias::query()->where('id_responsables_cierre', $katherin->id_responsables_cierre)->firstOrFail();
        $this->actingAs($user)->delete(route('financial.closing.settings.responsibles.alias.destroy', $alias))->assertRedirect();
        $this->assertSame(['Erica Paez'], ClosingResponsible::nameResolver()(['Erica Paez Katherin Baron']));

        // Agregar un usuario con el nombre de un alias crea su propio responsable y el alias deja de aplicarse.
        $homonym = User::factory()->create(['name' => 'Erica Paez', 'last_name' => 'Katherin Baron', 'is_active' => true]);
        $this->actingAs($user)->post(route('financial.closing.settings.responsibles.store'), ['user_id' => $homonym->id])->assertRedirect();
        $this->assertSame(['Erica Paez Katherin Baron'], ClosingResponsible::nameResolver()(['Erica Paez Katherin Baron']));
    }

    public function test_merge_validates_selection_and_requires_settings_permission(): void
    {
        $activity = $this->makeActivity([], ['a@colvanet.com', 'b@colvanet.com']);
        [$first, $second] = $activity->responsibles->pluck('id_responsables_cierre')->all();

        $this->actingAs($this->userWith(['closing.view_all', 'closing.edit']))
            ->post(route('financial.closing.settings.responsibles.merge'), ['origen' => [$first], 'destino' => [$second]])
            ->assertForbidden();

        $user = $this->userWith();
        $this->actingAs($user)
            ->post(route('financial.closing.settings.responsibles.merge'), ['origen' => [$first], 'destino' => [$first]])
            ->assertSessionHasErrors('destino');
        $this->actingAs($user)
            ->post(route('financial.closing.settings.responsibles.merge'), ['origen' => [], 'destino' => [$second]])
            ->assertSessionHasErrors('origen');
        $this->actingAs($user)
            ->post(route('financial.closing.settings.responsibles.merge'), ['origen' => [999999], 'destino' => [$second]])
            ->assertSessionHasErrors('origen.0');

        $this->assertSame(2, $activity->fresh()->responsibles()->count());
        $this->assertSame(0, ClosingResponsibleAlias::query()->count());
    }

    public function test_areas_can_be_merged_across_years_and_reimport_uses_the_alias(): void
    {
        Mail::fake();
        $user = $this->userWith();
        $this->actingAs($user)->post(route('financial.closing.import'), ['archivo' => $this->fixtureFile()]);
        $other = $this->makeActivity([1 => '2027-01-20']); // Cronograma 2027, área "Operaciones".

        $nomina = ClosingArea::query()->where('nombre', 'Nomina')->firstOrFail();
        $operaciones = ClosingArea::query()->where('nombre', 'Operaciones')->firstOrFail();
        $target = ClosingArea::query()->create(['nombre' => 'Talento Humano', 'is_active' => true]);

        $this->actingAs($user)
            ->post(route('financial.closing.settings.areas.merge'), [
                'origen' => [$nomina->id_areas_cierre, $operaciones->id_areas_cierre],
                'destino' => $target->id_areas_cierre,
            ])
            ->assertRedirect(route('financial.closing.settings.index', ['tab' => 'areas']))
            ->assertSessionHas('success', fn ($m) => str_contains($m, '4 actividad(es)'));

        $this->assertModelMissing($nomina);
        $this->assertModelMissing($operaciones);
        $this->assertSame($target->id_areas_cierre, $other->fresh()->id_areas_cierre);
        $this->assertSame(3, ClosingActivity::query()->where('id_areas_cierre', $target->id_areas_cierre)->whereHas('schedule', fn ($q) => $q->where('anio', 2026))->count());
        $this->assertEqualsCanonicalizing(['Nomina', 'Operaciones'], ClosingAreaAlias::query()->pluck('nombre')->all());

        // El Excel sin corregir no recrea las áreas ni duplica actividades.
        $this->actingAs($user)
            ->post(route('financial.closing.import'), ['archivo' => $this->fixtureFile()])
            ->assertSessionHas('import_report', fn ($r) => $r['created'] === 0 && $r['unchanged'] === 6);
        $this->assertDatabaseMissing('areas_cierre', ['nombre' => 'Nomina']);
        $this->assertSame(4, ClosingActivity::query()->where('id_areas_cierre', $target->id_areas_cierre)->count());

        $this->actingAs($user)->get(route('financial.closing.settings.index', ['tab' => 'areas']))
            ->assertOk()
            ->assertSee('Fusionar áreas')
            ->assertSee('Nombres anteriores:');

        // Quitar el alias: el nombre vuelve a importarse como área nueva.
        $alias = ClosingAreaAlias::query()->where('nombre', 'Nomina')->firstOrFail();
        $this->actingAs($user)->delete(route('financial.closing.settings.areas.alias.destroy', $alias))->assertRedirect();
        $this->assertSame('Nomina', ClosingArea::nameResolver()('Nomina'));
        $this->assertSame('Talento Humano', ClosingArea::nameResolver()('operaciones'));
    }

    public function test_renaming_area_or_responsible_keeps_old_name_for_reimport(): void
    {
        Mail::fake();
        $user = $this->userWith();
        $this->actingAs($user)->post(route('financial.closing.import'), ['archivo' => $this->fixtureFile()]);

        $area = ClosingArea::query()->where('nombre', 'Recepcion')->firstOrFail();
        $responsible = ClosingResponsible::query()->where('nombre', 'Andres Fajardo')->firstOrFail();

        $this->actingAs($user)->put(route('financial.closing.settings.areas.update', $area), ['nombre' => 'Recepción y Archivo'])->assertRedirect();
        $andres = User::factory()->create(['name' => 'Andrés', 'last_name' => 'Fajardo Díaz', 'is_active' => true]);
        $this->actingAs($user)->put(route('financial.closing.settings.responsibles.update', $responsible), ['user_id' => $andres->id])->assertRedirect();
        $this->assertSame('Andrés Fajardo Díaz', $responsible->fresh()->nombre);
        // Un cambio solo de tildes o mayúsculas no crea alias.
        $this->actingAs($user)->put(route('financial.closing.settings.areas.update', $area), ['nombre' => 'RECEPCION Y ARCHIVO'])->assertRedirect();

        $this->assertSame(['Recepcion'], $area->aliases()->pluck('nombre')->all());
        $this->assertSame(['Andres Fajardo'], $responsible->aliases()->pluck('nombre')->all());

        $this->actingAs($user)
            ->post(route('financial.closing.import'), ['archivo' => $this->fixtureFile()])
            ->assertSessionHas('import_report', fn ($r) => $r['created'] === 0 && $r['unchanged'] === 6 && $r['new_responsibles'] === 0);
        $this->assertDatabaseMissing('areas_cierre', ['nombre' => 'Recepcion']);
        $this->assertDatabaseMissing('responsables_cierre', ['nombre' => 'Andres Fajardo']);
        $this->assertSame(2, $area->activities()->count());
    }

    public function test_area_merge_validates_selection_and_requires_settings_permission(): void
    {
        $first = ClosingArea::query()->create(['nombre' => 'Contol Interno', 'is_active' => true]);
        $second = ClosingArea::query()->create(['nombre' => 'CONTROL INTERNO', 'is_active' => true]);

        $this->actingAs($this->userWith(['closing.view_all', 'closing.edit']))
            ->post(route('financial.closing.settings.areas.merge'), ['origen' => [$first->id_areas_cierre], 'destino' => $second->id_areas_cierre])
            ->assertForbidden();

        $user = $this->userWith();
        $this->actingAs($user)
            ->post(route('financial.closing.settings.areas.merge'), ['origen' => [$first->id_areas_cierre], 'destino' => $first->id_areas_cierre])
            ->assertSessionHasErrors('destino');
        $this->actingAs($user)
            ->post(route('financial.closing.settings.areas.merge'), ['origen' => [$first->id_areas_cierre]])
            ->assertSessionHasErrors('destino');

        $this->assertSame(2, ClosingArea::query()->count());
        $this->assertSame(0, ClosingAreaAlias::query()->count());

        // El formulario de actividad traduce un área escrita con un nombre fusionado.
        $this->actingAs($user)->post(route('financial.closing.settings.areas.merge'), ['origen' => [$first->id_areas_cierre], 'destino' => $second->id_areas_cierre]);
        $this->assertSame('CONTROL INTERNO', ClosingArea::nameResolver()('Contol  interno'));
    }

    public function test_new_field_options_only_show_for_list_type(): void
    {
        $user = $this->userWith();
        $url = route('financial.closing.settings.index', ['tab' => 'campos']);

        // Tipo por defecto (texto): opciones ocultas y deshabilitadas, no obligatorias.
        $html = $this->actingAs($user)->get($url)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="field-opciones-wrap"\s+hidden\s*>/', $html);
        $this->assertMatchesRegularExpression('/<textarea id="field-opciones"[^>]*\sdisabled\s*>/', $html);

        // Al volver con un error de una lista, el campo queda visible y obligatorio.
        $html = $this->actingAs($user)->withSession(['_old_input' => ['tipo' => 'seleccion']])->get($url)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="field-opciones-wrap"\s*>/', $html);
        $this->assertMatchesRegularExpression('/<textarea id="field-opciones"[^>]*\srequired\s*>/', $html);

        // Para otros tipos el servidor no exige opciones.
        $this->actingAs($user)->post(route('financial.closing.settings.fields.store'), ['etiqueta' => 'Medio', 'tipo' => 'texto'])
            ->assertSessionHasNoErrors();
    }

    public function test_custom_fields_are_configurable_and_validated(): void
    {
        $user = $this->userWith();

        $this->actingAs($user)->post(route('financial.closing.settings.fields.store'), [
            'etiqueta' => 'Medio de entrega', 'tipo' => 'seleccion', 'opciones' => "Athento\nCorreo", 'obligatorio' => 1,
        ])->assertRedirect();
        $field = ClosingField::query()->where('clave', 'medio_de_entrega')->firstOrFail();

        $concept = [
            'id_areas_cierre' => ClosingArea::findOrCreateByName('Compras')->id_areas_cierre,
            'concepto' => 'Activos menor cuantia',
            'usuarios' => [$user->id],
        ];
        $payload = fn (array $extra = []) => ['anio' => 2027, 'conceptos' => [$concept + $extra]];

        $this->actingAs($user)->post(route('financial.closing.store'), $payload())->assertSessionHasErrors('conceptos.0.campos.medio_de_entrega');
        $this->actingAs($user)->post(route('financial.closing.store'), $payload(['campos' => ['medio_de_entrega' => 'Fax']]))->assertSessionHasErrors('conceptos.0.campos.medio_de_entrega');
        $this->actingAs($user)->post(route('financial.closing.store'), $payload(['campos' => ['medio_de_entrega' => 'Athento']]))->assertRedirect();
        $this->assertSame('Athento', ClosingActivity::query()->firstOrFail()->customValue('medio_de_entrega'));

        // Los campos esenciales no se pueden desactivar.
        $essential = ClosingField::system('concepto');
        $this->actingAs($user)->post(route('financial.closing.settings.fields.toggle', $essential));
        $this->assertTrue($essential->fresh()->is_active);

        $this->actingAs($user)->post(route('financial.closing.settings.fields.toggle', $field));
        $this->assertFalse($field->fresh()->is_active);
    }

    public function test_statuses_can_be_created_and_closed_status_stops_alerts(): void
    {
        $user = $this->userWith();
        $activity = $this->makeActivity([3 => '2027-03-26']);

        $this->actingAs($user)->post(route('financial.closing.settings.statuses.store'), ['nombre' => 'Entregado parcialmente', 'color' => '#0ea5e9', 'tipo' => 'cerrado'])->assertRedirect();
        $status = ClosingStatus::query()->where('nombre', 'Entregado parcialmente')->firstOrFail();

        $this->actingAs($user)->patchJson(route('financial.closing.cell', [$activity, 3]), ['fecha' => '2027-03-26', 'id_estados_cierre' => $status->id_estados_cierre])->assertOk();
        $this->assertSame(0, ClosingAlert::query()->scheduled()->count());

        $system = ClosingStatus::byKey(ClosingStatus::PENDING);
        $this->actingAs($user)->post(route('financial.closing.settings.statuses.toggle', $system));
        $this->assertTrue($system->fresh()->is_active);
    }

    public function test_computed_conditions_are_listed_apart_and_cannot_become_manual(): void
    {
        $user = $this->userWith();
        $activity = $this->makeActivity([3 => '2027-03-26']);
        $scheduled = ClosingAlert::query()->scheduled()->count();

        // Todas las condiciones calculadas existen en el catálogo, ninguna es asignable.
        foreach (ClosingStatus::CONDITIONS as $condition) {
            $this->assertSame(ClosingStatus::TYPE_COMPUTED, ClosingStatus::byKey($condition['clave'])?->tipo, $condition['clave']);
        }
        $this->assertEqualsCanonicalizing(['pendiente', 'en_proceso', 'completado'], ClosingStatus::assignable()->pluck('clave')->all());

        $this->actingAs($user)->get(route('financial.closing.settings.index', ['tab' => 'estados']))->assertOk()
            ->assertSeeInOrder(['Estados configurables', 'Pendiente', 'En proceso', 'Completado', 'Condiciones calculadas por el sistema',
                'Vencido', 'Vence hoy', 'Próximo a vencer', 'Sin fecha programada', 'No aplica', 'Requiere revisión']);

        // Desde Ajustes solo cambia el color: el nombre y el tipo se ignoran.
        $today = ClosingStatus::byKey('ind_hoy');
        $this->actingAs($user)->put(route('financial.closing.settings.statuses.update', $today), ['nombre' => 'Otro', 'tipo' => 'abierto', 'color' => '#AA00BB'])
            ->assertSessionHasNoErrors();
        $today->refresh();
        $this->assertSame(['Vence hoy', 'calculado', '#aa00bb'], [$today->nombre, $today->tipo, $today->color]);
        $this->assertNotContains('ind_hoy', ClosingStatus::assignable()->pluck('clave')->all());

        // No se pueden asignar ni desactivar, y las alertas no cambian.
        $this->actingAs($user)->patchJson(route('financial.closing.cell', [$activity, 3]), ['fecha' => '2027-03-26', 'id_estados_cierre' => $today->id_estados_cierre])
            ->assertUnprocessable();
        $this->actingAs($user)->post(route('financial.closing.settings.statuses.toggle', $today));
        $this->assertTrue($today->fresh()->is_active);
        $this->assertSame($scheduled, ClosingAlert::query()->scheduled()->count());
    }

    public function test_cc_users_are_saved_and_can_view_but_not_modify_the_activity(): void
    {
        $manager = $this->userWith(['closing.view_all', 'closing.create', 'closing.edit', 'closing.status', 'closing.toggle']);
        $area = ClosingArea::findOrCreateByName('Operaciones');
        $responsible = User::factory()->create(['name' => 'Ana', 'last_name' => 'Responsable', 'email' => 'ana@colvanet.com']);
        // En copia sin ningún permiso del cronograma, y otro con permisos de edición pero sin ser responsable.
        $ccPlain = $this->userWith([], ['name' => 'Carlos', 'last_name' => 'Copia', 'email' => 'carlos@colvanet.com']);
        $ccEditor = $this->userWith(['closing.view_own', 'closing.edit', 'closing.status', 'closing.toggle'], ['email' => 'editor@colvanet.com']);
        $outsider = $this->userWith([]);

        $this->actingAs($manager)->post(route('financial.closing.store'), [
            'anio' => 2027,
            'conceptos' => [[
                'id_areas_cierre' => $area->id_areas_cierre,
                'concepto' => 'Conciliación bancaria',
                'usuarios' => [$responsible->id],
                'copias' => [$ccPlain->id, $ccEditor->id],
                'meses' => [3 => ['fecha' => '2027-03-26']],
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $activity = ClosingActivity::query()->where('concepto', 'Conciliación bancaria')->firstOrFail();
        $this->assertEqualsCanonicalizing([$ccPlain->id, $ccEditor->id], $activity->ccUsers->pluck('id')->all());

        // El formulario de edición muestra la selección.
        $form = $this->actingAs($manager)->get(route('financial.closing.edit', $activity))->assertOk()
            ->assertSee('Enviar copia a (CC)')->getContent();
        $this->assertMatchesRegularExpression('/name="copias\[\]" value="' . $ccPlain->id . '"\s+checked/', $form);

        // En copia sin permisos: ve el módulo y la actividad, solo para consulta.
        $this->actingAs($ccPlain)->get(route('financial.closing.index', ['anio' => 2027]))->assertOk()
            ->assertSee('Cronograma Cierre')
            ->assertSee('Conciliación bancaria')
            ->assertSee('En copia')
            ->assertDontSee(route('financial.closing.edit', $activity))
            ->assertDontSee('data-editable="1"', false);

        // En copia con permisos de edición (rol), pero no responsable: tampoco puede modificarla.
        $this->actingAs($ccEditor)->get(route('financial.closing.index', ['anio' => 2027]))->assertOk()
            ->assertSee('Conciliación bancaria')
            ->assertDontSee(route('financial.closing.edit', $activity));
        $this->actingAs($ccEditor)->get(route('financial.closing.edit', $activity))->assertForbidden();
        $this->actingAs($ccEditor)->put(route('financial.closing.update', $activity), ['concepto' => 'X'])->assertForbidden();
        $this->actingAs($ccEditor)->post(route('financial.closing.toggle', $activity))->assertForbidden();
        $this->actingAs($ccEditor)->patchJson(route('financial.closing.cell', [$activity, 3]), ['fecha' => '2027-03-30'])->assertForbidden();
        $this->assertTrue($activity->fresh()->is_active);

        // Sin permisos ni copia: sin acceso.
        $this->actingAs($outsider)->get(route('financial.closing.index'))->assertForbidden();

        // Quitar la copia al editar.
        $this->actingAs($manager)->put(route('financial.closing.update', $activity), [
            'id_areas_cierre' => $area->id_areas_cierre,
            'concepto' => 'Conciliación bancaria',
            'usuarios' => [$responsible->id],
            'copias' => [$ccEditor->id],
            'meses' => [3 => ['fecha' => '2027-03-26']],
        ])->assertSessionHasNoErrors();
        $this->assertSame([$ccEditor->id], $activity->fresh()->ccUsers->pluck('id')->all());
        $this->actingAs($ccPlain)->get(route('financial.closing.index'))->assertForbidden();
    }

    public function test_deadline_alerts_go_to_responsibles_and_cc_without_duplicates(): void
    {
        Mail::fake();
        $activity = $this->makeActivity([3 => '2027-03-26'], ['dugar@colvanet.com']);
        $cc = User::factory()->create(['name' => 'Laura', 'last_name' => 'Copia', 'email' => 'laura@colvanet.com']);
        // El responsable también está en copia: no debe recibir dos veces.
        $sameAsResponsible = User::factory()->create(['email' => 'dugar@colvanet.com']);
        $activity->ccUsers()->sync([$cc->id, $sameAsResponsible->id]);

        foreach (['2027-03-21' => ClosingAlert::TYPE_BEFORE, '2027-03-25' => ClosingAlert::TYPE_DAY_BEFORE, '2027-03-26' => ClosingAlert::TYPE_DUE] as $day => $type) {
            $this->travelTo("{$day} 07:00:00");
            $this->assertSame(1, app(ClosingAlertService::class)->run()['sent'], $day);
            Mail::assertSent(ClosingDeadlineAlertMail::class, fn ($mail) => $mail->type === $type
                && $mail->hasTo('dugar@colvanet.com') && $mail->hasCc('laura@colvanet.com')
                && count($mail->to) === 1 && count($mail->cc) === 1);
        }
        Mail::assertSent(ClosingDeadlineAlertMail::class, 3);

        $sent = ClosingAlert::query()->where('tipo', ClosingAlert::TYPE_DUE)->first();
        $this->assertEqualsCanonicalizing(
            [['dugar@colvanet.com', 'para'], ['laura@colvanet.com', 'copia']],
            collect($sent->destinatarios)->map(fn ($r) => [$r['email'], $r['tipo']])->all()
        );
    }

    public function test_status_change_notifies_responsibles_and_cc_once_and_only_on_real_changes(): void
    {
        Mail::fake();
        $user = $this->userWith(attributes: ['name' => 'Juan', 'last_name' => 'Pérez']);
        $activity = $this->makeActivity([3 => '2027-03-26'], ['dugar@colvanet.com']);
        $activity->update(['concepto' => 'Conciliación bancaria']);
        $cc = User::factory()->create(['email' => 'laura@colvanet.com']);
        $activity->ccUsers()->sync([$cc->id, User::factory()->create(['email' => 'dugar@colvanet.com'])->id]);
        $inProgress = ClosingStatus::byKey(ClosingStatus::IN_PROGRESS);
        $cell = fn (array $body) => $this->actingAs($user)->patchJson(route('financial.closing.cell', [$activity, 3]), $body + ['fecha' => '2027-03-26'])->assertOk();

        // Pendiente → En proceso desde la celda.
        $this->travelTo('2026-12-22 15:30:00');
        $cell(['id_estados_cierre' => $inProgress->id_estados_cierre]);
        Mail::assertSent(ClosingStatusChangedMail::class, 1);
        Mail::assertSent(ClosingStatusChangedMail::class, function (ClosingStatusChangedMail $mail) {
            $html = $mail->render();

            return $mail->hasTo('dugar@colvanet.com') && count($mail->to) === 1
                && $mail->hasCc('laura@colvanet.com') && count($mail->cc) === 1
                && $mail->envelope()->subject === 'Actualización de estado - Cronograma de Cierre'
                && $mail->previousStatus === 'Pendiente' && $mail->newStatus === 'En proceso'
                && str_contains($html, 'Conciliación bancaria')
                && str_contains($html, 'marzo de 2027')
                && str_contains($html, 'Juan Pérez')
                && str_contains($html, '22/12/2026 15:30');
        });

        // Guardar sin cambiar el estado (mismo estado, otra fecha u observación) no envía nada.
        $cell(['id_estados_cierre' => $inProgress->id_estados_cierre]);
        $cell(['id_estados_cierre' => $inProgress->id_estados_cierre, 'observaciones' => 'Nota']);
        Mail::assertSent(ClosingStatusChangedMail::class, 1);

        // Desde el formulario de edición: En proceso → Completado.
        $base = [
            'id_areas_cierre' => $activity->id_areas_cierre,
            'concepto' => 'Conciliación bancaria',
            'responsables' => $activity->responsibles->pluck('id_responsables_cierre')->all(),
        ];
        $this->actingAs($user)->put(route('financial.closing.update', $activity), $base + [
            'meses' => [3 => ['fecha' => '2027-03-26', 'observaciones' => 'Nota', 'id_estados_cierre' => ClosingStatus::completedId()]],
        ])->assertSessionHasNoErrors();
        Mail::assertSent(ClosingStatusChangedMail::class, 2);
        Mail::assertSent(ClosingStatusChangedMail::class, fn ($mail) => $mail->previousStatus === 'En proceso' && $mail->newStatus === 'Completado');

        // Guardar el formulario otra vez sin cambios de estado: nada.
        $this->actingAs($user)->put(route('financial.closing.update', $activity), $base + [
            'meses' => [3 => ['fecha' => '2027-03-26', 'observaciones' => 'Nota', 'id_estados_cierre' => ClosingStatus::completedId()]],
        ])->assertSessionHasNoErrors();
        Mail::assertSent(ClosingStatusChangedMail::class, 2);

        // Un mes nuevo (sin estado anterior) no es un cambio de estado.
        $this->actingAs($user)->patchJson(route('financial.closing.cell', [$activity, 4]), ['fecha' => '2027-04-24', 'id_estados_cierre' => $inProgress->id_estados_cierre])->assertOk();
        Mail::assertSent(ClosingStatusChangedMail::class, 2);
        Mail::assertNotSent(ClosingDeadlineAlertMail::class);
    }

    public function test_show_in_table_controls_section_and_notes_columns(): void
    {
        $user = $this->userWith();
        $activity = $this->makeActivity([3 => '2027-03-26']);
        $activity->update(['seccion' => 'ANEXOS PARA IMPUESTOS', 'observaciones' => 'Nota de la actividad']);
        $activity->deadlinesByMonth()[3]->update(['observaciones' => 'Nota del mes']);
        $url = route('financial.closing.index', ['anio' => 2027]);
        $setField = fn (string $key, bool $show) => $this->actingAs($user)
            ->put(route('financial.closing.settings.fields.update', ClosingField::system($key)), ['mostrar_en_tabla' => $show ? 1 : null])
            ->assertSessionHasNoErrors();

        $setField('seccion', true);
        $setField('observaciones', true);
        $this->actingAs($user)->get($url)->assertOk()
            ->assertSee('class="section-row', false)
            ->assertSee('title="Nota de la actividad"', false)
            ->assertSee('class="flag-note"', false)
            ->assertSee('Obs.: Nota del mes');

        $setField('seccion', false);
        $setField('observaciones', false);
        $this->actingAs($user)->get($url)->assertOk()
            ->assertSee('Provisiones de ingresos')
            ->assertDontSee('class="section-row', false)
            ->assertDontSee('title="Nota de la actividad"', false)
            ->assertDontSee('class="flag-note"', false)
            ->assertDontSee('Obs.: Nota del mes');

        // Los datos se conservan: el editor de la celda sigue recibiendo la observación.
        $this->assertSame('Nota del mes', $activity->deadlinesByMonth()[3]->fresh()->observaciones);
        $this->actingAs($user)->get($url)->assertSee('Nota del mes');
    }

    public function test_changing_status_updates_cell_color_and_indicator_totals(): void
    {
        $user = $this->userWith();
        // Fecha vencida: antes solo "Completado" cambiaba su aspecto.
        $activity = $this->makeActivity([11 => '2026-11-27', 12 => '2027-01-20']);
        $inProgress = ClosingStatus::byKey(ClosingStatus::IN_PROGRESS);
        $pending = ClosingStatus::byKey(ClosingStatus::PENDING);
        $filtros = ['anio' => '2027'];

        $json = $this->actingAs($user)->patchJson(route('financial.closing.cell', [$activity, 11]), ['fecha' => '2026-11-27', 'id_estados_cierre' => $inProgress->id_estados_cierre, 'filtros' => $filtros])
            ->assertOk()->json();
        $this->assertStringContainsString('Vencido', $json['html']);
        $this->assertMatchesRegularExpression('/class="cell-status" style="color: ' . $inProgress->color . ';[^"]*">En proceso</', $json['html']);
        $this->assertSame(1, $json['summary']['vencido']);

        $json = $this->actingAs($user)->patchJson(route('financial.closing.cell', [$activity, 11]), ['fecha' => '2026-11-27', 'id_estados_cierre' => $pending->id_estados_cierre, 'filtros' => $filtros])
            ->assertOk()->json();
        $this->assertMatchesRegularExpression('/class="cell-status" style="color: ' . $pending->color . ';[^"]*">Pendiente</', $json['html']);

        // Completar actualiza la celda y los totales de las tarjetas.
        $json = $this->actingAs($user)->patchJson(route('financial.closing.cell', [$activity, 11]), ['fecha' => '2026-11-27', 'id_estados_cierre' => ClosingStatus::completedId(), 'filtros' => $filtros])
            ->assertOk()->json();
        $this->assertStringContainsString('ind-completado', $json['html']);
        $this->assertSame(0, $json['summary']['vencido']);
        $this->assertSame(1, $json['summary']['completado']);
        $this->assertSame(1, $json['summary']['abierto']);

        // Un estado abierto sin condición (fecha futura) también muestra su color.
        $json = $this->actingAs($user)->patchJson(route('financial.closing.cell', [$activity, 12]), ['fecha' => '2027-01-20', 'id_estados_cierre' => $inProgress->id_estados_cierre])
            ->assertOk()->json();
        $this->assertMatchesRegularExpression('/class="cell-month ind-abierto[^"]*"[^>]*style="--ind: ' . $inProgress->color . ';/', $json['html']);
        $this->assertStringContainsString('>En proceso</span>', $json['html']);
    }

    public function test_missing_conditions_are_created_when_opening_states_settings(): void
    {
        $user = $this->userWith();
        // Base de datos sin las condiciones nuevas (migración aún no ejecutada).
        ClosingStatus::query()->whereIn('clave', ['ind_hoy', 'ind_proximo', 'ind_sin_fecha', 'ind_no_aplica', 'ind_revision'])->delete();
        ClosingStatus::query()->where('clave', ClosingStatus::OVERDUE)->update(['color' => '#123456']);
        ClosingStatus::flushCache();

        $this->actingAs($user)->get(route('financial.closing.settings.index', ['tab' => 'estados']))->assertOk()
            ->assertDontSee('Pendiente de actualizar la base de datos');

        foreach (ClosingStatus::CONDITIONS as $condition) {
            $this->assertNotNull(ClosingStatus::query()->where('clave', $condition['clave'])->where('tipo', ClosingStatus::TYPE_COMPUTED)->first(), $condition['clave']);
        }
        // Las existentes no se tocan y no se duplican al volver a abrir.
        $this->assertSame('#123456', ClosingStatus::query()->where('clave', ClosingStatus::OVERDUE)->value('color'));
        $this->actingAs($user)->get(route('financial.closing.settings.index', ['tab' => 'estados']))->assertOk();
        $this->assertSame(1, ClosingStatus::query()->where('clave', 'ind_sin_fecha')->count());

        // Ya se puede cambiar su color y se ve en el cronograma.
        $this->actingAs($user)->put(route('financial.closing.settings.statuses.update', ClosingStatus::byKey('ind_sin_fecha')), ['color' => '#0f766e'])->assertSessionHasNoErrors();
        $this->makeActivity([3 => '2027-03-26']);
        $this->actingAs($user)->get(route('financial.closing.index', ['anio' => 2027]))->assertOk()
            ->assertSee('.ind-sin_fecha { --ind: #0f766e;', false)
            ->assertSee('class="cell-month ind-sin_fecha', false);
    }

    public function test_new_states_get_their_color_and_keep_alert_behavior(): void
    {
        Mail::fake();
        $user = $this->userWith();
        $activity = $this->makeActivity([3 => '2027-03-26', 4 => '2027-04-24']);

        $this->actingAs($user)->post(route('financial.closing.settings.statuses.store'), ['nombre' => 'En revisión', 'color' => '#0E7490', 'tipo' => 'abierto'])->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('financial.closing.settings.statuses.store'), ['nombre' => 'Entregado', 'color' => '#4D7C0F', 'tipo' => 'cerrado'])->assertSessionHasNoErrors();
        $review = ClosingStatus::byKey('en_revision');
        $delivered = ClosingStatus::byKey('entregado');
        $this->assertSame(['#0e7490', 'abierto', '#4d7c0f', 'cerrado'], [$review->color, $review->tipo, $delivered->color, $delivered->tipo]);

        $this->actingAs($user)->patchJson(route('financial.closing.cell', [$activity, 3]), ['fecha' => '2027-03-26', 'id_estados_cierre' => $review->id_estados_cierre])->assertOk();
        $this->actingAs($user)->patchJson(route('financial.closing.cell', [$activity, 4]), ['fecha' => '2027-04-24', 'id_estados_cierre' => $delivered->id_estados_cierre])->assertOk();

        // Abierto sigue con sus alertas; cerrado las cancela.
        $byMonth = $activity->fresh()->deadlinesByMonth();
        $this->assertSame(3, $byMonth[3]->alerts()->scheduled()->count());
        $this->assertSame(0, $byMonth[4]->alerts()->scheduled()->count());

        $html = $this->actingAs($user)->get(route('financial.closing.index', ['anio' => 2027]))->assertOk()
            ->assertSee('En revisión')->assertSee('Entregado')->getContent();
        $this->assertMatchesRegularExpression('/class="cell-month ind-abierto[^"]*"[^>]*style="--ind: #0e7490;/', $html);
        $this->assertMatchesRegularExpression('/class="cell-month ind-completado[^"]*"[^>]*style="--ind: #4d7c0f;/', $html);
    }

    public function test_status_and_condition_colors_are_saved_and_shown_in_schedule(): void
    {
        $user = $this->userWith();
        // 10/12 vencido, 15/12 hoy, 18/12 próximo, abril pendiente, mayo en proceso, junio completado, julio N/A.
        $activity = $this->makeActivity([1 => '2026-12-10', 2 => '2026-12-15', 3 => '2026-12-18', 4 => '2027-04-20', 5 => '2027-05-20', 6 => '2027-06-20', 7 => 'N/A']);
        $byMonth = $activity->deadlinesByMonth();
        $byMonth[5]->update(['id_estados_cierre' => ClosingStatus::byKey(ClosingStatus::IN_PROGRESS)->id_estados_cierre]);
        $byMonth[6]->update(['id_estados_cierre' => ClosingStatus::completedId()]);
        $byMonth[2]->update(['requiere_revision' => true, 'nota_revision' => 'Validar']);

        $colors = [
            ClosingStatus::PENDING => '#111111', ClosingStatus::IN_PROGRESS => '#222222', ClosingStatus::COMPLETED => '#333333',
            ClosingStatus::OVERDUE => '#444444', 'ind_hoy' => '#555555', 'ind_proximo' => '#666666',
            'ind_sin_fecha' => '#777777', 'ind_no_aplica' => '#888888', 'ind_revision' => '#999999',
        ];

        foreach ($colors as $key => $color) {
            $status = ClosingStatus::byKey($key);
            $payload = $status->isComputed() ? ['color' => $color] : ['nombre' => $status->nombre, 'color' => $color, 'tipo' => $status->tipo, 'orden' => $status->orden];
            $this->actingAs($user)->put(route('financial.closing.settings.statuses.update', $status), $payload)->assertSessionHasNoErrors();
        }

        // Se conservan (nueva lectura de la base de datos, como al recargar la página).
        ClosingStatus::flushCache();
        foreach ($colors as $key => $color) {
            $this->assertSame($color, ClosingStatus::query()->where('clave', $key)->value('color'), $key);
        }

        $html = $this->actingAs($user)->get(route('financial.closing.index', ['anio' => 2027]))->assertOk()->getContent();

        // Celdas de la tabla: cada una con el color de su estado o condición.
        foreach (['#444444' => 'vencido', '#555555' => 'hoy', '#666666' => 'proximo', '#111111' => 'abierto', '#222222' => 'abierto', '#333333' => 'completado', '#888888' => 'no_aplica', '#777777' => 'sin_fecha'] as $color => $key) {
            $this->assertMatchesRegularExpression('/class="cell-month ind-' . $key . '[^"]*"[^>]*style="--ind: ' . $color . ';/', $html, "{$key} {$color}");
        }

        // Tarjetas de indicadores y marca de revisión.
        foreach (['vencido' => '#444444', 'hoy' => '#555555', 'proximo' => '#666666', 'abierto' => '#111111', 'completado' => '#333333', 'sin_fecha' => '#777777', 'no_aplica' => '#888888', 'revision' => '#999999'] as $key => $color) {
            $this->assertStringContainsString(".ind-{$key} { --ind: {$color};", $html);
        }
        $this->assertStringContainsString('.flag-review { color: #999999; }', $html);
        $this->assertStringContainsString('class="cell-month ind-hoy has-review', $html);
    }

    public function test_new_year_copies_structure_with_proposed_dates_pending_validation(): void
    {
        Mail::fake();
        $user = $this->userWith();
        $source = $this->makeActivity([1 => '2027-01-23', 2 => 'N/A']);
        $ccUser = User::factory()->create();
        $source->ccUsers()->sync([$ccUser->id]);

        $this->actingAs($user)->post(route('financial.closing.settings.years.store'), [
            'anio' => 2028,
            'copiar_de' => $source->id_cronogramas_cierre,
            'fechas' => 'proponer',
        ])->assertRedirect();

        $copy = ClosingSchedule::query()->where('anio', 2028)->firstOrFail()->activities()->with(['responsibles', 'deadlines'])->firstOrFail();
        $this->assertSame('Provisiones de ingresos', $copy->concepto);
        $this->assertCount(1, $copy->responsibles);
        $this->assertSame([$ccUser->id], $copy->ccUsers()->pluck('users.id')->all());
        $january = $copy->deadlinesByMonth()[1];
        $this->assertSame('2028-01-23', $january->fecha_vencimiento->toDateString());
        $this->assertTrue($january->es_propuesta);
        $this->assertSame(0, $january->alerts()->count());

        $this->actingAs($user)->post(route('financial.closing.settings.years.validate', $copy->schedule))->assertRedirect();
        $this->assertFalse($january->fresh()->es_propuesta);
        $this->assertSame(3, $january->alerts()->count());

        // Copia sin fechas.
        $this->actingAs($user)->post(route('financial.closing.settings.years.store'), ['anio' => 2029, 'copiar_de' => $source->id_cronogramas_cierre, 'fechas' => 'ninguna']);
        $this->assertSame(0, ClosingSchedule::query()->where('anio', 2029)->firstOrFail()->deadlines()->count());

        $this->actingAs($user)->post(route('financial.closing.settings.years.store'), ['anio' => 2029])->assertSessionHasErrors('anio');
    }

    // ------------------------------------------------------------------ Segunda fecha de vencimiento

    public function test_a_month_can_have_an_optional_second_date_saved_and_shown_when_editing(): void
    {
        $user = $this->userWith();
        $area = ClosingArea::findOrCreateByName('Recepcion');
        $andres = User::factory()->create(['name' => 'Andres', 'last_name' => 'Prueba', 'email' => 'andres@colvanet.com', 'is_active' => true]);

        $this->actingAs($user)->get(route('financial.closing.create'))
            ->assertOk()
            ->assertSee('Agregar otra fecha')
            ->assertSee('[meses][9][fecha_2]', false);

        $this->actingAs($user)->post(route('financial.closing.store'), [
            'anio' => 2027,
            'seccion' => '',
            'conceptos' => [[
                'id_areas_cierre' => $area->id_areas_cierre,
                'concepto' => 'Cierre radicacion en recepcion',
                'usuarios' => [$andres->id],
                'meses' => [
                    8 => ['fecha' => '2027-08-17'],
                    9 => ['fecha' => '2027-09-17', 'fecha_2' => '2027-09-18'],
                    10 => ['fecha' => '2027-10-16', 'fecha_2' => '2027-10-16'], // iguales: una sola fecha
                    11 => ['fecha_2' => '2027-11-18'],                          // solo la segunda: pasa a principal
                    12 => ['no_aplica' => 1, 'fecha_2' => '2027-12-18'],         // N/A: sin fechas
                ],
            ]],
        ])->assertRedirect();

        $this->assertSame(1, ClosingActivity::query()->count());
        $activity = ClosingActivity::query()->firstOrFail();
        $byMonth = $activity->deadlinesByMonth();
        $this->assertCount(5, $byMonth);
        $this->assertNull($byMonth[8]->fecha_vencimiento_2);
        $this->assertSame('2027-09-17', $byMonth[9]->fecha_vencimiento->toDateString());
        $this->assertSame('2027-09-18', $byMonth[9]->fecha_vencimiento_2->toDateString());
        $this->assertFalse($byMonth[9]->requiere_revision);
        $this->assertNull($byMonth[10]->fecha_vencimiento_2);
        $this->assertSame('2027-11-18', $byMonth[11]->fecha_vencimiento->toDateString());
        $this->assertNull($byMonth[11]->fecha_vencimiento_2);
        $this->assertTrue($byMonth[12]->no_aplica);
        $this->assertNull($byMonth[12]->fecha_vencimiento_2);

        // Al editar aparece la segunda fecha y el cronograma muestra ambas.
        $this->actingAs($user)->get(route('financial.closing.edit', $activity))
            ->assertOk()
            ->assertSee('value="2027-09-18"', false);
        $this->actingAs($user)->get(route('financial.closing.index', ['anio' => 2027]))
            ->assertOk()
            ->assertSee('17/09/2027')
            ->assertSee('18/09/2027')
            ->assertSee('cell-date-2', false);

        // Quitar la segunda fecha no afecta la principal.
        $this->actingAs($user)->put(route('financial.closing.update', $activity), [
            'id_areas_cierre' => $area->id_areas_cierre,
            'concepto' => 'Cierre radicacion en recepcion',
            'usuarios' => [$andres->id],
            'meses' => [8 => ['fecha' => '2027-08-17'], 9 => ['fecha' => '2027-09-17'], 10 => ['fecha' => '2027-10-16'], 11 => ['fecha' => '2027-11-18', 'fecha_2' => '2027-11-19'], 12 => ['no_aplica' => 1]],
        ])->assertRedirect();

        $byMonth = $activity->fresh()->deadlinesByMonth();
        $this->assertSame('2027-09-17', $byMonth[9]->fecha_vencimiento->toDateString());
        $this->assertNull($byMonth[9]->fecha_vencimiento_2);
        $this->assertSame('2027-11-19', $byMonth[11]->fecha_vencimiento_2->toDateString());
        $this->assertSame(1, ClosingActivity::query()->count());

        $this->actingAs($user)->put(route('financial.closing.update', $activity), [
            'id_areas_cierre' => $area->id_areas_cierre,
            'concepto' => 'Cierre radicacion en recepcion',
            'usuarios' => [$andres->id],
            'meses' => [9 => ['fecha' => '2027-09-17', 'fecha_2' => 'no-es-fecha']],
        ])->assertSessionHasErrors('meses.9.fecha_2');
    }

    public function test_cell_edit_saves_keeps_and_removes_the_second_date(): void
    {
        $user = $this->userWith();
        $activity = $this->makeActivity([9 => '2027-09-17']);
        $deadline = $activity->deadlinesByMonth()[9];

        $this->actingAs($user)
            ->patchJson(route('financial.closing.cell', [$activity, 9]), ['fecha' => '2027-09-17', 'fecha_2' => '2027-09-18'])
            ->assertOk()
            ->assertJsonPath('warning', false)
            ->assertJsonPath('html', fn ($html) => str_contains($html, '18/09/2027') && str_contains($html, 'cell-date-2'));
        $this->assertSame('2027-09-18', $deadline->fresh()->fecha_vencimiento_2->toDateString());
        $this->assertSame(6, $deadline->alerts()->scheduled()->count());

        // Sin el campo (p. ej. solo cambia el estado) la segunda fecha se conserva.
        $this->actingAs($user)->patchJson(route('financial.closing.cell', [$activity, 9]), ['fecha' => '2027-09-17', 'observaciones' => 'Nota'])->assertOk();
        $this->assertSame('2027-09-18', $deadline->fresh()->fecha_vencimiento_2->toDateString());

        // Quitarla deja la principal y solo sus tres alertas.
        $this->actingAs($user)->patchJson(route('financial.closing.cell', [$activity, 9]), ['fecha' => '2027-09-17', 'fecha_2' => null])->assertOk();
        $deadline->refresh();
        $this->assertNull($deadline->fecha_vencimiento_2);
        $this->assertSame('2027-09-17', $deadline->fecha_vencimiento->toDateString());
        $this->assertSame(3, $deadline->alerts()->scheduled()->count());

        $this->actingAs($user)->patchJson(route('financial.closing.cell', [$activity, 9]), ['fecha' => '2027-09-17', 'fecha_2' => 'x'])
            ->assertStatus(422)->assertJsonValidationErrors('fecha_2');
    }

    public function test_alerts_are_sent_independently_for_both_dates_and_not_duplicated_when_equal(): void
    {
        Mail::fake();
        $activity = $this->makeActivity([3 => '2027-03-10']);
        $deadline = $activity->deadlinesByMonth()[3];
        $deadline->update(['fecha_vencimiento_2' => '2027-03-26']);

        $this->assertSame(6, $deadline->alerts()->scheduled()->count());
        $this->assertSame(1, ClosingActivity::query()->count());
        $this->assertSame(1, $activity->deadlines()->count());

        $service = app(ClosingAlertService::class);
        $expected = [
            '2027-03-05' => [ClosingAlert::TYPE_BEFORE, '2027-03-10'],
            '2027-03-09' => [ClosingAlert::TYPE_DAY_BEFORE, '2027-03-10'],
            '2027-03-10' => [ClosingAlert::TYPE_DUE, '2027-03-10'],
            '2027-03-21' => [ClosingAlert::TYPE_BEFORE, '2027-03-26'],
            '2027-03-25' => [ClosingAlert::TYPE_DAY_BEFORE, '2027-03-26'],
            '2027-03-26' => [ClosingAlert::TYPE_DUE, '2027-03-26'],
        ];
        foreach (\Carbon\CarbonPeriod::create('2027-03-01', '2027-03-28') as $day) {
            $this->travelTo($day->format('Y-m-d') . ' 07:00:00');
            $sent = $service->run()['sent'];
            $this->assertSame(isset($expected[$day->format('Y-m-d')]) ? 1 : 0, $sent, $day->format('Y-m-d'));
            $this->assertSame(0, $service->run()['sent']);
        }
        Mail::assertSent(ClosingDeadlineAlertMail::class, 6);
        foreach ($expected as [$type, $due]) {
            Mail::assertSent(ClosingDeadlineAlertMail::class, fn ($mail) => $mail->type === $type
                && $mail->dueOn?->toDateString() === $due
                && $mail->hasTo('dugar@colvanet.com'));
        }
        // El correo de la segunda fecha muestra la segunda fecha.
        Mail::assertSent(ClosingDeadlineAlertMail::class, fn ($mail) => $mail->dueOn?->toDateString() === '2027-03-26'
            && str_contains($mail->render(), ClosingDeadline::spanishDate(\Carbon\Carbon::parse('2027-03-26'))));

        // Fechas iguales: solo tres alertas.
        $other = $activity->deadlines()->create(['mes' => 5, 'fecha_vencimiento' => '2027-05-20', 'fecha_vencimiento_2' => '2027-05-20']);
        $this->assertNull($other->fresh()->fecha_vencimiento_2);
        $this->assertSame(3, $other->alerts()->count());
    }

    public function test_indicator_uses_the_next_pending_date(): void
    {
        $deadline = $this->makeActivity([3 => '2027-03-10'])->deadlinesByMonth()[3];
        $deadline->update(['fecha_vencimiento_2' => '2027-03-26']);

        $this->assertSame('abierto', $deadline->indicator(\Carbon\Carbon::parse('2027-03-01'))['key']);
        $this->assertSame('proximo', $deadline->indicator(\Carbon\Carbon::parse('2027-03-07'))['key']);
        $this->assertSame('hoy', $deadline->indicator(\Carbon\Carbon::parse('2027-03-10'))['key']);
        $this->assertSame('abierto', $deadline->indicator(\Carbon\Carbon::parse('2027-03-11'))['key']);
        $this->assertSame('hoy', $deadline->indicator(\Carbon\Carbon::parse('2027-03-26'))['key']);
        $this->assertSame('vencido', $deadline->indicator(\Carbon\Carbon::parse('2027-03-27'))['key']);
    }

    public function test_second_date_survives_export_reimport_and_year_copy(): void
    {
        Mail::fake();
        $user = $this->userWith();
        $activity = $this->makeActivity([8 => '2027-08-17', 9 => '2027-09-17']);
        $deadline = $activity->deadlinesByMonth()[9];
        $deadline->update(['fecha_vencimiento_2' => '2027-09-18', 'observaciones' => 'Antes de las 12 m.']);

        $path = $this->actingAs($user)->get(route('financial.closing.export', ['anio' => 2027]))->assertOk()->getFile()->getPathname();
        $copy = tempnam(sys_get_temp_dir(), 'exp') . '.xlsx';
        copy($path, $copy);

        // Las dos fechas se ven en la celda del mes, una debajo de la otra; no van en el comentario.
        $sheet = IOFactory::load($copy)->getSheetByName('CRONOGRAMA 2027');
        $this->assertSame("17/09/2027\n18/09/2027", $sheet->getCell('L3')->getValue());
        $this->assertTrue($sheet->getStyle('L3')->getAlignment()->getWrapText());
        $this->assertGreaterThanOrEqual(30, $sheet->getRowDimension(3)->getRowHeight());
        $this->assertSame('Antes de las 12 m.', $sheet->getComment('L3')->getText()->getPlainText());
        // Un mes con una sola fecha conserva el formato de fecha actual.
        $this->assertTrue(is_numeric($sheet->getCell('K3')->getValue()));
        $this->assertStringContainsString('mmmm', $sheet->getStyle('K3')->getNumberFormat()->getFormatCode());
        $this->assertSame('2027-08-17', ExcelDate::excelToDateTimeObject($sheet->getCell('K3')->getValue())->format('Y-m-d'));

        $deadline->update(['fecha_vencimiento_2' => null]);
        $this->actingAs($user)
            ->post(route('financial.closing.import'), ['archivo' => new UploadedFile($copy, 'export.xlsx', null, null, true)])
            ->assertSessionHas('import_report', fn ($r) => $r['created'] === 0);

        $deadline->refresh();
        $this->assertSame(1, ClosingActivity::query()->count());
        $this->assertSame('2027-09-17', $deadline->fecha_vencimiento->toDateString());
        $this->assertSame('2027-09-18', $deadline->fecha_vencimiento_2->toDateString());
        $this->assertSame('Antes de las 12 m.', $deadline->observaciones);
        $this->assertNull($activity->deadlinesByMonth()[8]->fecha_vencimiento_2);

        $this->actingAs($user)->post(route('financial.closing.settings.years.store'), [
            'anio' => 2028,
            'copiar_de' => $activity->id_cronogramas_cierre,
            'fechas' => 'proponer',
        ])->assertRedirect();
        $september = ClosingSchedule::query()->where('anio', 2028)->firstOrFail()->activities()->firstOrFail()->deadlinesByMonth()[9];
        $this->assertSame('2028-09-17', $september->fecha_vencimiento->toDateString());
        $this->assertSame('2028-09-18', $september->fecha_vencimiento_2->toDateString());
    }

    // ------------------------------------------------------------------ Aviso de nueva actividad

    public function test_new_activity_notifies_responsibles_and_cc_by_mail_and_bell_once(): void
    {
        Mail::fake();
        $creator = $this->userWith();
        $area = ClosingArea::findOrCreateByName('Operaciones');
        $ana = User::factory()->create(['name' => 'Ana', 'last_name' => 'Uno', 'email' => 'ana@colvanet.com', 'is_active' => true]);
        $beto = User::factory()->create(['name' => 'Beto', 'last_name' => 'Dos', 'email' => 'beto@colvanet.com', 'is_active' => true]);
        $carla = User::factory()->create(['name' => 'Carla', 'last_name' => 'Tres', 'email' => 'carla@colvanet.com', 'is_active' => true]);

        $this->actingAs($creator)->post(route('financial.closing.store'), [
            'anio' => 2027,
            'conceptos' => [[
                'id_areas_cierre' => $area->id_areas_cierre,
                'concepto' => 'Conciliación bancaria',
                'usuarios' => [$ana->id, $beto->id],
                // Beto es responsable y está en copia: un solo aviso por canal.
                'copias' => [$beto->id, $carla->id],
                'meses' => [9 => ['fecha' => '2027-09-17', 'fecha_2' => '2027-09-18'], 10 => ['no_aplica' => 1]],
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $activity = ClosingActivity::query()->where('concepto', 'Conciliación bancaria')->firstOrFail();

        // Correo: Para responsables, CC copias, sin repetir a Beto.
        Mail::assertSent(ClosingActivityCreatedMail::class, 1);
        Mail::assertSent(ClosingActivityCreatedMail::class, function (ClosingActivityCreatedMail $mail) use ($activity) {
            $html = $mail->render();

            return $mail->hasTo('ana@colvanet.com') && $mail->hasTo('beto@colvanet.com')
                && $mail->hasCc('carla@colvanet.com') && ! $mail->hasCc('beto@colvanet.com')
                && count($mail->to) === 2 && count($mail->cc) === 1
                && $mail->subject === 'Nueva actividad asignada - Cronograma de Cierre'
                && str_contains($html, 'Conciliación bancaria')
                && str_contains($html, 'Se te ha asignado una actividad en el Cronograma de Cierre Contable')
                && str_contains($html, '17/09/2027 y 18/09/2027')
                && str_contains($html, e($activity->url()));
        });

        // Campana: una notificación para cada uno (Beto solo una) y ninguna para quien la creó.
        foreach ([$ana, $beto, $carla] as $user) {
            $notifications = $user->fresh()->notifications;
            $this->assertCount(1, $notifications, $user->email);
            $data = $notifications->first()->data;
            $this->assertSame('Nueva actividad asignada', $data['title']);
            $this->assertSame('Se te ha asignado una actividad en el Cronograma de Cierre Contable.', $data['body']);
            $this->assertSame('Conciliación bancaria · Operaciones', $data['extra']);
            $this->assertSame($activity->url(), $data['url']);
            $this->assertSame('closing_activity', $notifications->first()->type);
        }
        $this->assertCount(0, $creator->fresh()->notifications);

        // La campana la muestra como las de Tareas y el enlace lleva a la actividad resaltada.
        $this->actingAs($carla)->getJson(route('notifications.index'))
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('notifications.0.title', 'Nueva actividad asignada')
            ->assertJsonPath('notifications.0.url', $activity->url());
        $this->assertStringContainsString('actividad=' . $activity->id_actividades_cierre, $activity->url());
        $this->assertStringEndsWith('#actividad-' . $activity->id_actividades_cierre, $activity->url());
        $this->actingAs($carla)->get(parse_url($activity->url(), PHP_URL_PATH) . '?' . parse_url($activity->url(), PHP_URL_QUERY))
            ->assertOk()
            ->assertSee('id="actividad-' . $activity->id_actividades_cierre . '"', false)
            ->assertSee('row-focus', false);

        // Editar la actividad no vuelve a enviar el aviso de creación.
        $this->actingAs($creator)->put(route('financial.closing.update', $activity), [
            'id_areas_cierre' => $area->id_areas_cierre,
            'concepto' => 'Conciliación bancaria',
            'usuarios' => [$ana->id, $beto->id],
            'copias' => [$carla->id],
            'meses' => [9 => ['fecha' => '2027-09-20']],
        ])->assertRedirect();
        Mail::assertSent(ClosingActivityCreatedMail::class, 1);
        $this->assertCount(1, $ana->fresh()->notifications);
    }

    public function test_each_new_concept_sends_its_own_notice(): void
    {
        Mail::fake();
        $creator = $this->userWith();
        $area = ClosingArea::findOrCreateByName('Nomina');
        $ana = User::factory()->create(['email' => 'ana@colvanet.com', 'is_active' => true]);

        $this->actingAs($creator)->post(route('financial.closing.store'), [
            'anio' => 2027,
            'seccion' => 'ANEXOS',
            'conceptos' => [
                ['id_areas_cierre' => $area->id_areas_cierre, 'concepto' => 'Anexo 1', 'usuarios' => [$ana->id]],
                ['id_areas_cierre' => $area->id_areas_cierre, 'concepto' => 'Anexo 2', 'usuarios' => [$ana->id]],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        Mail::assertSent(ClosingActivityCreatedMail::class, 2);
        Mail::assertSent(ClosingActivityCreatedMail::class, fn ($mail) => $mail->activity->concepto === 'Anexo 1' && $mail->cc === []);
        $this->assertCount(2, $ana->fresh()->notifications);
    }
}
