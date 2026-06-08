<?php

namespace App\Http\Controllers;

use App\Models\Locacao;
use App\Services\AssinafyService;
use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class Contrato extends Controller
{
    // -------------------------------------------------------------------------
    // Helpers de formatação (reutilizados em todos os métodos de impressão)
    // -------------------------------------------------------------------------

    private function formatarDadosLocacao(Locacao $locacao): array
    {
        Carbon::setLocale('pt-BR');

        $CPF_LENGTH = 11;
        $cnpj_cpf   = preg_replace("/\D/", '', $locacao->Cliente->cpf_cnpj);

        if (strlen($cnpj_cpf) === $CPF_LENGTH) {
            $cpfCnpj = preg_replace("/(\d{3})(\d{3})(\d{3})(\d{2})/", "$1.$2.$3-$4", $cnpj_cpf);
        } else {
            $cpfCnpj = preg_replace("/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/", "$1.$2.$3/$4-$5", $cnpj_cpf);
        }

        return [
            'locacao'  => $locacao,
            'dataAtual' => Carbon::now(),
            'cpfCnpj'  => $cpfCnpj,
            'tel_1'    => $locacao->Cliente->telefone_1,
            'tel_2'    => $locacao->Cliente->telefone_2,
        ];
    }

    public function gerarPdfContent(Locacao $locacao, int $contrato): string
    {
        $dados = $this->formatarDadosLocacao($locacao);
        $view  = $contrato === 1 ? 'pdf.locacao.contrato' : 'pdf.locacao.contrato2';

        return Pdf::loadView($view, $dados)->output();
    }

    // -------------------------------------------------------------------------
    // Impressão — Contrato 1
    // -------------------------------------------------------------------------

    public function printLocacao($id)
    {
        $locacao = Locacao::findOrFail($id);
        $dados   = $this->formatarDadosLocacao($locacao);

        return Pdf::loadView('pdf.locacao.contrato', $dados)->stream();
    }

    // -------------------------------------------------------------------------
    // Impressão — Contrato 2
    // -------------------------------------------------------------------------

    public function printLocacao2($id)
    {
        $locacao = Locacao::findOrFail($id);
        $dados   = $this->formatarDadosLocacao($locacao);

        return Pdf::loadView('pdf.locacao.contrato2', $dados)->stream();
    }

    // -------------------------------------------------------------------------
    // Envio para assinatura eletrônica (Assinafy)
    // Recebe o número do contrato (1 ou 2) via parâmetro de rota
    // -------------------------------------------------------------------------

    public function enviarParaAssinatura(Request $request, Locacao $locacao, int $contrato)
    {
        // Valida qual template de contrato deve ser usado
        if (!in_array($contrato, [1, 2])) {
            abort(404, 'Contrato inválido.');
        }

        try {
            // 1. Gera o PDF do contrato escolhido
            $dados = $this->formatarDadosLocacao($locacao);
            $view  = $contrato === 1 ? 'pdf.locacao.contrato' : 'pdf.locacao.contrato2';

            $pdfContent = Pdf::loadView($view, $dados)->output();
            $filename   = "contrato-{$locacao->id}-modelo{$contrato}.pdf";

            // 2. Monta os signatários — cliente obrigatório + locadora (você)
            $signatarios = [
                [
                    'name'  => $locacao->cliente->nome,
                    'email' => $locacao->cliente->email,
                    'step'  => 1,
                ],
                // Adicione mais signatários se necessário:
                // ['name' => 'Testemunha', 'email' => '...', 'step' => 2],
            ];

            // 3. Envia para a Assinafy
            $service  = new AssinafyService();
            $resultado = $service->enviarDocumento(
                pdfContent:   $pdfContent,
                filename:     $filename,
                signatarios:  $signatarios,
                titulo:       "Contrato de Locação #{$locacao->id} — Modelo {$contrato}",
                diasExpiracao: 30
            );

            // 4. Persiste o ID do documento e o status na locação
            $locacao->update([
                'assinafy_document_id' => $resultado['id'],
                'assinafy_status'      => 'sent',
            ]);

            Log::info('Contrato enviado para assinatura', [
                'locacao_id'  => $locacao->id,
                'contrato'    => $contrato,
                'document_id' => $resultado['id'],
                'signing_url' => $resultado['signing_url'],
            ]);

            return response()->json([
                'success'     => true,
                'message'     => 'Contrato enviado para assinatura com sucesso!',
                'signing_url' => $resultado['signing_url'],
                'document_id' => $resultado['id'],
            ]);

        } catch (\Throwable $e) {
            Log::error('Erro ao enviar contrato para assinatura', [
                'locacao_id' => $locacao->id,
                'contrato'   => $contrato,
                'error'      => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erro ao enviar para assinatura: ' . $e->getMessage(),
            ], 500);
        }
    }

    // -------------------------------------------------------------------------
    // Consulta de status da assinatura
    // -------------------------------------------------------------------------

    public function statusAssinatura(Locacao $locacao)
    {
        if (!$locacao->assinafy_document_id) {
            return response()->json([
                'status'  => null,
                'message' => 'Nenhum documento de assinatura associado a esta locação.',
            ]);
        }

        try {
            $service = new AssinafyService();
            $data    = $service->statusDocumento($locacao->assinafy_document_id);

            // Atualiza o status local caso tenha mudado
            $novoStatus = $data['status'] ?? $locacao->assinafy_status;
            if ($novoStatus !== $locacao->assinafy_status) {
                $locacao->update(['assinafy_status' => $novoStatus]);
            }

            return response()->json([
                'success'          => true,
                'assinafy_status'  => $novoStatus,
                'document'         => $data,
            ]);

        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    // -------------------------------------------------------------------------
    // Download do PDF assinado (disponível após status = 'certificated')
    // -------------------------------------------------------------------------

    public function downloadAssinado(Locacao $locacao)
    {
        if (!$locacao->assinafy_document_id) {
            abort(404, 'Nenhum documento de assinatura associado a esta locação.');
        }

        try {
            $service = new AssinafyService();
            $pdf     = $service->downloadFinalAssinado($locacao->assinafy_document_id);

            return response($pdf, 200, [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => 'inline; filename="contrato-assinado-' . $locacao->id . '.pdf"',
            ]);

        } catch (\Throwable $e) {
            Log::error('Erro ao baixar contrato assinado', [
                'locacao_id' => $locacao->id,
                'error'      => $e->getMessage(),
            ]);

            abort(500, $e->getMessage());
        }
    }
}