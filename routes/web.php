<?php

use App\Http\Controllers\Contrato;
use App\Http\Controllers\FichaAgendamento;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::get('/', function () { return redirect('/admin'); })->name('login');

// ------------------------------------------------------------------
// Impressão de contratos (Contrato 1 e Contrato 2)
// ------------------------------------------------------------------
Route::get('pdf/locacao/{id}',  [Contrato::class, 'printLocacao'])->name('imprimirLocacao');
Route::get('pdf/locacao2/{id}', [Contrato::class, 'printLocacao2'])->name('imprimirLocacao2');

Route::get('pdf/agendamento/{id}', [FichaAgendamento::class, 'printAgendamento'])->name('imprimirAgendamento');

// ------------------------------------------------------------------
// Assinatura eletrônica via Assinafy
// O parâmetro {contrato} indica qual modelo foi escolhido (1 ou 2)
// ------------------------------------------------------------------

// Envia o contrato escolhido para assinatura
Route::post(
    '/locacao/{locacao}/contrato/{contrato}/assinar',
    [Contrato::class, 'enviarParaAssinatura']
)->name('assinarLocacaoContrato')->middleware('auth');

// Consulta o status da assinatura da locação
Route::get(
    '/locacao/{locacao}/assinafy/status',
    [Contrato::class, 'statusAssinatura']
)->name('statusAssinaturaLocacao')->middleware('auth');

// Download do PDF assinado (disponível após status = 'certificated')
Route::get(
    '/locacao/{locacao}/download-assinado',
    [Contrato::class, 'downloadAssinado']
)->name('downloadAssinadoLocacao')->middleware('auth');

// ------------------------------------------------------------------
// Webhook da Assinafy (sem CSRF — chamada externa)
// ------------------------------------------------------------------
Route::post('/webhooks/assinafy', [App\Http\Controllers\AssinafyWebhookController::class, 'handle'])
    ->name('webhooks.assinafy')
    ->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class]);