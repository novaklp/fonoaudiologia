<?php

use App\Http\Controllers\AgendaFeedController;
use App\Http\Controllers\AgendaPdfController;
use App\Http\Controllers\CobroAnalyzeController;
use App\Http\Controllers\CollectionFileController;
use App\Http\Controllers\CollectionReportPdfController;
use App\Http\Controllers\CommissionFileController;
use App\Http\Controllers\CommissionReportPdfController;
use App\Http\Controllers\DocumentFileController;
use App\Http\Controllers\InvoiceFileController;
use App\Http\Controllers\MasterWorkbookController;
use App\Http\Controllers\MonthlyBalancePdfController;
use App\Http\Controllers\PortfolioPdfController;
use App\Http\Controllers\ReceiptFileController;
use App\Http\Middleware\EnsureActive;
use App\Livewire;
use App\Models\AuditoriaLog;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect(Usuario::exists() ? '/inicio' : '/configuracion-inicial'));
Route::middleware('guest')->group(function () {
    Route::get('/ingresar', Livewire\Login::class)->name('login');
    Route::get('/configuracion-inicial', Livewire\Setup::class)->name('setup');
});
Route::middleware(['auth', EnsureActive::class])->group(function () {
    Route::view('/inicio', 'dashboard')->name('dashboard');
    Route::get('/comisiones', Livewire\CommissionDirectory::class)->name('commissions');
    Route::get('/comisiones/{settlementId}/archivos/{mediaId}', CommissionFileController::class)->whereNumber(['settlementId', 'mediaId'])->name('commissions.file');
    Route::get('/pacientes/{patientId}/documentos', Livewire\DocumentDirectory::class)->whereNumber('patientId')->name('patient-documents');
    Route::get('/pacientes/{patientId}/documentos/{documentId}/archivo', DocumentFileController::class)->whereNumber(['patientId', 'documentId'])->name('documents.file');
    Route::get('/facturas/{invoiceId}/archivos/{mediaId}', InvoiceFileController::class)->whereNumber(['invoiceId', 'mediaId'])->name('invoices.file');
    Route::get('/cobros', Livewire\CollectionDirectory::class)->name('collections');
    Route::get('/reportes/cobros/pdf', CollectionReportPdfController::class)->name('collection-report.pdf');
    Route::get('/reportes/cobros', Livewire\CollectionReport::class)->name('collection-report');
    Route::get('/reportes/comisiones/pdf', CommissionReportPdfController::class)->name('commission-report.pdf');
    Route::get('/reportes/comisiones', Livewire\CommissionReport::class)->name('commission-report');
    Route::get('/reportes/balanza/pdf', MonthlyBalancePdfController::class)->name('balance-report.pdf');
    Route::get('/reportes/balanza', Livewire\MonthlyBalanceReport::class)->name('balance-report');
    Route::get('/reportes/libro-maestro/xlsx', MasterWorkbookController::class)->name('master-workbook.xlsx');
    Route::get('/reportes/libro-maestro', Livewire\MasterWorkbookReport::class)->name('master-workbook');
    Route::post('/cobros/analizar', CobroAnalyzeController::class)->middleware('throttle:15,1')->name('collections.analyze');
    Route::get('/cobros/{collectionId}/archivos/{mediaId}', CollectionFileController::class)->whereNumber(['collectionId', 'mediaId'])->name('collections.file');
    Route::get('/recibos/{receiptId}/archivos/{mediaId}', ReceiptFileController::class)->whereNumber(['receiptId', 'mediaId'])->name('receipts.file');
    Route::get('/recibos', Livewire\ReceiptDirectory::class)->name('receipts');
    Route::get('/cartera/pdf', PortfolioPdfController::class)->name('portfolio.pdf');
    Route::get('/cartera', Livewire\PortfolioDirectory::class)->name('portfolio');
    Route::get('/alertas', Livewire\CollectionAlerts::class)->name('collection-alerts');
    Route::get('/facturas', Livewire\InvoiceDirectory::class)->name('invoices');
    Route::get('/agenda/eventos', AgendaFeedController::class)->name('agenda-events');
    Route::get('/agenda/pdf', AgendaPdfController::class)->name('agenda-pdf');
    Route::get('/agenda', Livewire\ScheduleDirectory::class)->name('agenda');
    Route::get('/pacientes/{patientId}/horarios', Livewire\ScheduleDirectory::class)->whereNumber('patientId')->name('patient-schedules');
    Route::get('/pacientes', Livewire\PatientDirectory::class)->name('patients');
    Route::get('/pacientes/{patientId}/autorizaciones', Livewire\PatientAuthorizations::class)->whereNumber('patientId')->name('authorizations');
    Route::get('/gestion/{kind}', Livewire\Catalog::class)->where('kind', 'clinicas|obras-sociales|resoluciones|usuarios')->name('catalog');
    Route::get('/configuracion', Livewire\Settings::class)->name('settings');
    Route::get('/auditoria', function () {
        Gate::authorize('administrar');

        return view('audit', ['logs' => AuditoriaLog::orderByDesc('aud_id')->paginate(25)]);
    })->name('audit');
    Route::post('/salir', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/ingresar');
    })->name('logout');
});
