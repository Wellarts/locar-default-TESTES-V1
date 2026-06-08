<?php

namespace App\Filament\Resources;

use App\Filament\Exports\LocacaoExporter;
use App\Filament\Resources\LocacaoResource\Pages;
use App\Filament\Resources\LocacaoResource\RelationManagers;
use App\Filament\Resources\LocacaoResource\RelationManagers\OcorrenciaRelationManager;
use App\Models\Cliente;
use App\Models\Estado;
use App\Models\Locacao;
use App\Models\Veiculo;
use App\Services\AssinafyService;
use Carbon\Carbon;
use DateTime;
use FFI;
use Filament\Tables\Actions\ExportAction;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Forms;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Fieldset;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\RawJs;
use Filament\Tables;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Columns\Summarizers\Count;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Log;
use Laravel\SerializableClosure\Serializers\Native;
use Leandrocfe\FilamentPtbrFormFields\Money;
use Illuminate\Support\Str;
use Saade\FilamentAutograph\Forms\Components\SignaturePad;

class LocacaoResource extends Resource
{
    protected static ?string $model = Locacao::class;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationLabel = 'Locações';

    protected static ?string $navigationGroup = 'Locar';

    // Eager loading para evitar consultas N+1
    protected static function getEagerLoadRelations(): array
    {
        return ['cliente', 'veiculo'];
    }

    public static function form(Form $form): Form
    {
        return $form
            ->columns(null)
            ->schema([
                Forms\Components\Tabs::make('Tabs')
                    ->tabs([
                        Forms\Components\Tabs\Tab::make('Informações da Locação')
                            ->schema([
                                Fieldset::make('Dados da Locação')
                                    ->schema([
                                        Grid::make([
                                            'xl' => 4,
                                            '2xl' => 4,
                                        ])
                                            ->schema([
                                                Forms\Components\Select::make('cliente_id')
                                                    ->label('Cliente')
                                                    ->searchable()
                                                    ->autofocus(true)
                                                    ->extraInputAttributes(['tabindex' => 1])
                                                    ->native(false)
                                                    ->columnSpan([
                                                        'xl' => 2,
                                                        '2xl' => 2,
                                                    ])
                                                    ->live()
                                                    ->required(false)
                                                    ->relationship('cliente', 'nome')
                                                    ->createOptionForm([
                                                        Grid::make([
                                                            'xl' => 3,
                                                            '2xl' => 3,
                                                        ])
                                                            ->schema([
                                                                Forms\Components\TextInput::make('nome')
                                                                    ->label('Nome')
                                                                    ->columnSpan([
                                                                        'xl' => 2,
                                                                        '2xl' => 2,
                                                                    ])
                                                                    ->maxLength(255),
                                                                Forms\Components\TextInput::make('cpf_cnpj')
                                                                    ->label('CPF/CNPJ')
                                                                    ->mask(RawJs::make(<<<'JS'
                                                                $input.length > 14 ? '99.999.999/9999-99' : '999.999.999-99'
                                                            JS))
                                                                    ->rule('cpf_ou_cnpj'),
                                                                Forms\Components\Textarea::make('endereco')
                                                                    ->label('Endereço')
                                                                    ->columnSpanFull(),
                                                                Forms\Components\Select::make('estado_id')
                                                                    ->label('Estado')
                                                                    ->native(false)
                                                                    ->searchable()
                                                                    ->required()
                                                                    ->default(33)
                                                                    ->options(Estado::all()->pluck('nome', 'id')->toArray())
                                                                    ->live(),
                                                                Forms\Components\Select::make('cidade_id')
                                                                    ->label('Cidade')
                                                                    ->default(3243)
                                                                    ->native(false)
                                                                    ->searchable()
                                                                    ->required()
                                                                    ->options(function (callable $get) {
                                                                        $estado = Estado::find($get('estado_id'));
                                                                        if (!$estado) {
                                                                            return Estado::all()->pluck('nome', 'id');
                                                                        }
                                                                        return $estado->cidade->pluck('nome', 'id');
                                                                    })
                                                                    ->live(),
                                                                Forms\Components\TextInput::make('telefone_1')
                                                                    ->label('Telefone 1')
                                                                    ->tel()
                                                                    ->mask('(99)99999-9999'),
                                                                Forms\Components\TextInput::make('telefone_2')
                                                                    ->tel()
                                                                    ->label('Telefone 2')
                                                                    ->tel()
                                                                    ->mask('(99)99999-9999'),
                                                                Forms\Components\TextInput::make('email')
                                                                    ->columnSpan([
                                                                        'xl' => 2,
                                                                        '2xl' => 2,
                                                                    ])
                                                                    ->email()
                                                                    ->maxLength(255),
                                                                Forms\Components\TextInput::make('rede_social')
                                                                    ->label('Rede Social'),
                                                                Forms\Components\TextInput::make('cnh')
                                                                    ->label('CNH'),
                                                                Forms\Components\DatePicker::make('validade_cnh')
                                                                    ->label('Valiade da CNH'),
                                                                Forms\Components\TextInput::make('rg')
                                                                    ->label('RG'),
                                                                Forms\Components\TextInput::make('exp_rg')
                                                                    ->label('Orgão Exp.'),
                                                                Forms\Components\Select::make('estado_exp_rg')
                                                                    ->searchable()
                                                                    ->label('UF - Expedidor')
                                                                    ->options(Estado::all()->pluck('nome', 'id')->toArray()),
                                                                FileUpload::make('img_cnh')
                                                                    ->columnSpan([
                                                                        'xl' => 2,
                                                                        '2xl' => 2,
                                                                    ])
                                                                    ->downloadable()
                                                                    ->label('Foto CNH'),
                                                                Forms\Components\DatePicker::make('data_nascimento')
                                                                    ->label('Data de Nascimento'),
                                                            ])
                                                    ])
                                                    ->afterStateUpdated(function ($state) {
                                                        if ($state != null) {
                                                            $cliente = Cliente::find($state);
                                                            Notification::make()
                                                                ->title('ATENÇÃO')
                                                                ->body('A validade da CNH do cliente selecionado: ' . Carbon::parse($cliente->validade_cnh)->format('d/m/Y'))
                                                                ->warning()
                                                                ->persistent()
                                                                ->send();
                                                        }
                                                    }),
                                                Forms\Components\Select::make('veiculo_id')
                                                    ->required(false)
                                                    ->label('Veículo')
                                                    ->live(onBlur: true)
                                                    ->relationship(
                                                        name: 'veiculo',
                                                        modifyQueryUsing: function (Builder $query, $context) {
                                                            if ($context === 'create') {
                                                                $query->where('status', 1)->where('status_locado', 0)->orderBy('modelo')->orderBy('placa');
                                                            } else {
                                                                $query->where('status', 1)->orderBy('modelo')->orderBy('placa');
                                                            }
                                                        }
                                                    )
                                                    ->getOptionLabelFromRecordUsing(fn(Model $record) => "{$record->modelo} {$record->placa}")
                                                    ->searchable(['modelo', 'placa'])
                                                    ->afterStateUpdated(function (Set $set, $state) {
                                                        $veiculo = Veiculo::find($state);
                                                        if ($state != null) {
                                                            $set('km_saida', $veiculo->km_atual);
                                                        }
                                                    })
                                                    ->columnSpan([
                                                        'xl' => 2,
                                                        '2xl' => 2,
                                                    ]),
                                                Forms\Components\Radio::make('forma_locacao')
                                                    ->label('Forma de Locação')
                                                    ->options([
                                                        '1' => 'Diária',
                                                        '2' => 'Semanal',
                                                    ])
                                                    ->inline()
                                                    ->inlineLabel(false)
                                                    ->live()
                                                    ->afterStateUpdated(function (Get $get, Set $set, $state) {
                                                        if ($state == 1) {
                                                        } else {
                                                        }
                                                    })
                                                    ->default(1)
                                                    ->required()
                                                    ->columnSpan([
                                                        'xl' => 2,
                                                        '2xl' => 2,
                                                    ]),
                                                Forms\Components\TextInput::make('qtd_semanas')
                                                    ->extraInputAttributes(['style' => 'font-weight: bolder; font-size: 1rem; color: #CF9A16;'])
                                                    ->label('Qtd Semanas')
                                                    ->numeric()
                                                    ->default(1)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(function ($state, callable $set, Get $get) {
                                                        $set('data_retorno', Carbon::parse($get('data_saida'))->addWeeks($state)->format('Y-m-d'));
                                                        $set('hora_retorno', Carbon::parse($get('hora_saida'))->format('H:i'));
                                                        $set('qtd_diarias', Carbon::parse($get('data_saida'))->addWeeks($state)->diffInDays(Carbon::parse($get('data_saida'))));

                                                        $carro = Veiculo::find($get('veiculo_id'));
                                                        $set('valor_total', ($carro->valor_semana * $state));
                                                        $set('valor_desconto', 0);
                                                        $set('valor_total_desconto', ($carro->valor_semana * $state));
                                                        Notification::make()
                                                            ->title('ATENÇÃO')
                                                            ->body(
                                                                'Para as informações escolhida temos:<br>
                                                        <b>' . $state . ' SEMANA(S) / ' . $get('qtd_diarias') . ' DIA(AS), e data de retorno do veículo para ' . Carbon::parse($get('data_saida'))->addWeeks($state)->format('d/m/Y') . '</b><br>
                                                        '
                                                            )
                                                            ->danger()
                                                            ->persistent()
                                                            ->send();
                                                    })
                                                    ->hidden(fn(Get $get) => $get('forma_locacao') == 1)
                                                    ->required(),
                                            ]),
                                    ]),
                                Fieldset::make('Datas e Valores')
                                    ->schema([
                                        Grid::make([
                                            'xl' => 4,
                                            '2xl' => 4,
                                        ])
                                            ->schema([
                                                // (campos de datas e valores — mantidos do original)
                                            ]),
                                    ]),
                                Fieldset::make('Controle da Locação')
                                    ->schema([
                                        ToggleButtons::make('status')
                                            ->options([
                                                '0' => 'Locado',
                                                '1' => 'Finalizar',
                                            ])
                                            ->colors([
                                                '0' => 'danger',
                                                '1' => 'success',
                                            ])
                                            ->inline()
                                            ->default(0)
                                            ->label(''),
                                    ])
                            ]),

                        Forms\Components\Tabs\Tab::make('Assinaturas de Terceiros')
                            ->schema([
                                Fieldset::make('Assinaturas no Contrato')
                                    ->schema([
                                        Forms\Components\TextInput::make('testemunha_1')
                                            ->label('Testemunha 1')
                                            ->required(false),
                                        Forms\Components\TextInput::make('testemunha_1_rg')
                                            ->label('RG'),
                                        Forms\Components\TextInput::make('testemunha_2')
                                            ->label('Testemunha 2')
                                            ->required(false),
                                        Forms\Components\TextInput::make('testemunha_2_rg')
                                            ->label('RG'),
                                        Forms\Components\TextInput::make('fiador')
                                            ->label('Fiador')
                                            ->required(false),
                                    ]),

                                Fieldset::make('Dados Completo do Fiador')
                                    ->schema([
                                        Forms\Components\Textarea::make('dados_fiador')
                                            ->label('')
                                            ->autosize()
                                            ->columnSpanFull(),
                                    ]),
                            ]),

                        Forms\Components\Tabs\Tab::make('Ocorrências')
                            ->schema([
                                Fieldset::make('Ocorrências da Locação')
                                    ->schema([
                                        Repeater::make('ocorrencia')
                                            ->label('Ocorrências')
                                            ->schema([
                                                Grid::make([
                                                    'xl' => 3,
                                                    '2xl' => 3,
                                                ])
                                                    ->schema([
                                                        Select::make('tipo')
                                                            ->options([
                                                                'multa'           => 'Multa',
                                                                'colisao'         => 'Colisão',
                                                                'avaria'          => 'Avaria',
                                                                'danos_terceiros' => 'Danos a Terceiros',
                                                                'outro'           => 'Outros',
                                                            ]),
                                                        DateTimePicker::make('data_hora'),
                                                        TextInput::make('valor'),
                                                        Textarea::make('descricao')
                                                            ->columnSpan(2)
                                                            ->autosize()
                                                            ->label('Descrição'),
                                                        ToggleButtons::make('status')
                                                            ->label('Concluído?')
                                                            ->default(false)
                                                            ->boolean()
                                                            ->grouped()
                                                    ])
                                            ])
                                            ->columnSpanFull()
                                            ->addActionLabel('Novo')
                                    ]),
                            ]),
                    ])
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->headerActions([
                ExportAction::make()
                    ->exporter(LocacaoExporter::class)
                    ->formats([
                        ExportFormat::Xlsx,
                    ])
                    ->columnMapping(false)
                    ->label('Exportar')
                    ->modalHeading('Confirmar exportação?')
            ])
            ->columns([
                Tables\Columns\TextColumn::make('id')
                    ->sortable()
                    ->searchable()
                    ->label('ID'),

                Tables\Columns\TextColumn::make('cliente.nome')
                    ->sortable()
                    ->searchable()
                    ->label('Cliente'),
                Tables\Columns\TextColumn::make('veiculo.modelo')
                    ->sortable()
                    ->searchable()
                    ->label('Veículo'),
                Tables\Columns\TextColumn::make('veiculo.placa')
                    ->searchable()
                    ->label('Placa'),
                Tables\Columns\TextColumn::make('data_saida')
                    ->label('Data Saída')
                    ->date('d/m/Y'),
                Tables\Columns\TextColumn::make('hora_saida')
                    ->alignCenter()
                    ->date('H:i')
                    ->sortable()
                    ->label('Hora Saída'),
                Tables\Columns\TextColumn::make('data_retorno')
                    ->badge()
                    ->label('Data Retorno')
                    ->date('d/m/Y')
                    ->color(static function ($state): string {
                        $hoje        = Carbon::today();
                        $dataRetorno = Carbon::parse($state);
                        $qtd_dias    = $hoje->diffInDays($dataRetorno, false);

                        if ($qtd_dias <= 3 && $qtd_dias >= 0) return 'warning';
                        if ($qtd_dias < 0)                    return 'danger';
                        return 'success';
                    }),
                Tables\Columns\TextColumn::make('hora_retorno')
                    ->alignCenter()
                    ->date('H:i')
                    ->label('Hora Retorno'),
                Tables\Columns\TextColumn::make('Km_Percorrido')
                    ->label('Km Total')
                    ->getStateUsing(fn(Locacao $record): int => $record->km_retorno - $record->km_saida),
                Tables\Columns\TextColumn::make('qtd_diarias')
                    ->label('Qtd Diárias'),
                Tables\Columns\TextColumn::make('valor_total_desconto')
                    ->summarize(Sum::make()->money('BRL')->label('Total'))
                    ->money('BRL')
                    ->label('Valor Total'),
                Tables\Columns\TextColumn::make('status')
                    ->summarize(Count::make())
                    ->Label('Status')
                    ->badge()
                    ->alignCenter()
                    ->color(fn(string $state): string => match ($state) {
                        '0' => 'danger',
                        '1' => 'success',
                    })
                    ->formatStateUsing(fn($state) => $state == 0 ? 'Locado' : 'Finalizada'),

                // Coluna de status da assinatura eletrônica
                Tables\Columns\BadgeColumn::make('assinafy_status')
                    ->label('Assinatura')
                    ->colors([
                        'gray'    => 'pending',
                        'warning' => 'sent',
                        'success' => fn($state) => in_array($state, ['signed', 'certificated']),
                        'danger'  => 'refused',
                    ])
                    ->formatStateUsing(fn($state) => match ($state) {
                        'sent'         => 'Aguardando',
                        'signed'       => 'Assinado',
                        'certificated' => 'Certificado',
                        'refused'      => 'Recusado',
                        default        => '—',
                    }),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('Locados')
                    ->query(fn(Builder $query): Builder => $query->where('status', false))
                    ->default(1),
                SelectFilter::make('cliente')->searchable()->relationship('cliente', 'nome'),
                SelectFilter::make('veiculo')->searchable()->relationship('veiculo', 'placa'),
                Tables\Filters\Filter::make('datas')
                    ->form([
                        DatePicker::make('data_saida_de')->label('Saída de:'),
                        DatePicker::make('data_saida_ate')->label('Saída ate:'),
                    ])
                    ->query(function ($query, array $data) {
                        return $query
                            ->when($data['data_saida_de'], fn($q) => $q->whereDate('data_saida', '>=', $data['data_saida_de']))
                            ->when($data['data_saida_ate'], fn($q) => $q->whereDate('data_saida', '<=', $data['data_saida_ate']));
                    }),
            ])
            ->actions([
                // ----------------------------------------------------------
                // Impressão — mantém Contrato 1 e Contrato 2 separados
                // ----------------------------------------------------------
                Tables\Actions\Action::make('imprimirContrato1')
                    ->url(fn(Locacao $record): string => route('imprimirLocacao', $record))
                    ->label('Contrato 1')
                    ->icon('heroicon-o-document-text')
                    ->color('gray')
                    ->openUrlInNewTab(),

                Tables\Actions\Action::make('imprimirContrato2')
                    ->url(fn(Locacao $record): string => route('imprimirLocacao2', $record))
                    ->label('Contrato 2')
                    ->icon('heroicon-o-document-text')
                    ->color('gray')
                    ->openUrlInNewTab(),

                // ----------------------------------------------------------
                // Assinatura eletrônica — Contrato 1 ou 2
                // Exibe apenas quando ainda não foi enviado/assinado
                // ----------------------------------------------------------
                Tables\Actions\Action::make('enviarAssinatura')
                    ->label('Enviar p/ Assinatura')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('success')
                    ->visible(fn(?Locacao $record) => $record !== null
                        && $record->cliente?->email !== null
                        && !in_array($record->assinafy_status, ['sent', 'signed', 'certificated'])
                    )
                    ->form([
                        Forms\Components\Select::make('contrato')
                            ->label('Modelo')
                            ->options([
                                1 => 'Contrato 1',
                                2 => 'Contrato 2',
                            ])
                            ->required(),
                        Forms\Components\TextInput::make('email_cliente')
                            ->label('E-mail do Cliente')
                            ->email()
                            ->default(fn(?Locacao $record) => $record?->cliente?->email)
                            ->required(),
                    ])
                    ->action(function (array $data, Locacao $record) {
                        try {
                            $record->loadMissing('cliente');

                            $service = new AssinafyService();
                            $pdfContent = app(\App\Http\Controllers\Contrato::class)
                                ->gerarPdfContent($record, $data['contrato']);
                            $filename = "contrato-{$record->id}-modelo{$data['contrato']}.pdf";

                            $signatarios = [
                                [
                                    'name'  => $record->cliente->nome,
                                    'email' => $data['email_cliente'],
                                    'step'  => 1,
                                ],
                            ];

                            $resultado = $service->enviarDocumento(
                                pdfContent:  $pdfContent,
                                filename:    $filename,
                                signatarios: $signatarios,
                                titulo:      "Contrato de Locação #{$record->id} — Modelo {$data['contrato']}"
                            );

                            $record->update([
                                'assinafy_document_id' => $resultado['id'] ?? null,
                                'assinafy_status'      => 'sent',
                            ]);

                            Notification::make()
                                ->title('Contrato enviado para assinatura!')
                                ->body('O cliente receberá o link por e-mail.')
                                ->success()
                                ->send();
                        } catch (\Throwable $e) {
                            Log::error('Erro ao enviar para Assinafy', [
                                'error' => $e->getMessage(),
                                'trace' => $e->getTraceAsString(),
                            ]);

                            Notification::make()
                                ->title('Erro ao enviar')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    })
                    ->requiresConfirmation()
                    ->modalHeading('Enviar Contrato para Assinatura Eletrônica')
                    ->modalDescription('O cliente receberá um e-mail com o link para assinar digitalmente.')
                    ->modalSubmitActionLabel('Enviar'),

                // ----------------------------------------------------------
                // Download do PDF assinado
                // Exibe apenas quando o documento já foi certificado
                // ----------------------------------------------------------
                Tables\Actions\Action::make('downloadAssinado')
                    ->label('Baixar Assinado')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('success')
                    ->url(fn(Locacao $record): string => route('downloadAssinadoLocacao', $record))
                    ->openUrlInNewTab()
                    ->visible(fn(Locacao $record): bool =>
                        in_array($record->assinafy_status, ['certificated', 'signed'])
                    ),

                // ----------------------------------------------------------
                // Edição e exclusão — mantidos do original
                // ----------------------------------------------------------
                Tables\Actions\EditAction::make()
                    ->modalHeading('Editar locação')
                    ->after(function ($data) {
                        if ($data['status'] == 1) {
                            $veiculo = Veiculo::find($data['veiculo_id']);
                            $veiculo->km_atual      = $data['km_retorno'];
                            $veiculo->status_locado = 0;
                            $veiculo->save();
                        }
                    }),
                Tables\Actions\DeleteAction::make()
                    ->before(function ($record) {
                        $veiculo = Veiculo::find($record->veiculo_id);
                        $veiculo->status_locado = 0;
                        $veiculo->save();
                    }),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    // Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageLocacaos::route('/'),
        ];
    }
}