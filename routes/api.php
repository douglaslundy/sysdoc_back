<?php

use App\Http\Controllers\AccessProfileController;
use App\Http\Controllers\ApiDocsController;
use App\Http\Controllers\CadastroPublicoController;
use App\Http\Controllers\AgendaColetaController;
use App\Http\Controllers\AlmoxarifadoCatalogController;
use App\Http\Controllers\AlmoxarifadoConfigController;
use App\Http\Controllers\AlmoxarifadoEstoqueController;
use App\Http\Controllers\AlmoxarifadoMovimentacaoController;
use App\Http\Controllers\AlmoxarifadoProdutoController;
use App\Http\Controllers\AlmoxarifadoRequisicaoController;
use App\Http\Controllers\AlvaraController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\CampoReferenciaController;
use App\Http\Controllers\CategoriaExameController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\ChatRealtimeConfigController;
use App\Http\Controllers\CidadaoAcsController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\DenunciaPublicaController;
use App\Http\Controllers\ClientHistoryController;
use App\Http\Controllers\ConformidadeCidadaoController;
use App\Http\Controllers\ConsultaPublicaController;
use App\Http\Controllers\DashboardAtalhoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PainelPublicoController;
use App\Http\Controllers\UserAtalhoController;
use App\Http\Controllers\DocumentApprovalController;
use App\Http\Controllers\DocumentConfigController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentTypeController;
use App\Http\Controllers\EditorImagemController;
use App\Http\Controllers\EmailConfigController;
use App\Http\Controllers\ErrorLogController;
use App\Http\Controllers\EstabelecimentoController;
use App\Http\Controllers\ExameCampoController;
use App\Http\Controllers\ExameController;
use App\Http\Controllers\FiscalizacaoAttachmentController;
use App\Http\Controllers\FiscalizacaoController;
use App\Http\Controllers\FiscalizacaoHistoricoController;
use App\Http\Controllers\IluminacaoDesfechoController;
use App\Http\Controllers\IluminacaoPosteController;
use App\Http\Controllers\OrdemServicoController;
use App\Http\Controllers\OsTipoServicoController;
use App\Http\Controllers\IluminacaoPosteFotoController;
use App\Http\Controllers\PessoaFotoController;
use App\Http\Controllers\KanbanController;
use App\Http\Controllers\LabConfigController;
use App\Http\Controllers\LetterAttachmentController;
use App\Http\Controllers\LetterController;
use App\Http\Controllers\MedicineComplianceController;
use App\Http\Controllers\MedicineDailyStatusController;
use App\Http\Controllers\MedicineItemController;
use App\Http\Controllers\MedicineMonthlyAcquisitionController;
use App\Http\Controllers\MedicinePanelSettingController;
use App\Http\Controllers\MedicinePublicationController;
use App\Http\Controllers\MedicineStockImportController;
use App\Http\Controllers\MedicineTransparencyPublicController;
use App\Http\Controllers\MedicoSolicitanteController;
use App\Http\Controllers\ModelController;
use App\Http\Controllers\MonitorApsConfigController;
use App\Http\Controllers\MonitorApsController;
use App\Http\Controllers\OrdinanceAttachmentController;
use App\Http\Controllers\OrdinanceController;
use App\Http\Controllers\PageCategoryController;
use App\Http\Controllers\PageViewAuditController;
use App\Http\Controllers\PainelEsusController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PedidoExameController;
use App\Http\Controllers\PharmacyCatalogAdminController;
use App\Http\Controllers\PharmacyCatalogController;
use App\Http\Controllers\ProtocolAlertController;
use App\Http\Controllers\ProtocolConfigController;
use App\Http\Controllers\ProtocolController;
use App\Http\Controllers\ProtocolOrganizationalUnitController;
use App\Http\Controllers\ProtocolTypeController;
use App\Http\Controllers\QRCodeLogController;
use App\Http\Controllers\QueueAttachmentController;
use App\Http\Controllers\QueueController;
use App\Http\Controllers\QueueTreatmentPlanController;
use App\Http\Controllers\QueueTreatmentSessionController;
use App\Http\Controllers\ResultadoExameController;
use App\Http\Controllers\RouteController;
use App\Http\Controllers\SectorController;
use App\Http\Controllers\SpecialityController;
use App\Http\Controllers\StateController;
use App\Http\Controllers\SystemNoticeController;
use App\Http\Controllers\SystemPageController;
use App\Http\Controllers\TripController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserEquipeApsController;
use App\Http\Controllers\AccessProfileSpecialityPermissionController;
use App\Http\Controllers\VehicleController;
use App\Http\Controllers\VigilanciaConfigController;
use App\Http\Controllers\PeticaoMotivoController;
use App\Http\Controllers\VigilanciaContatoWhatsappController;
use App\Http\Controllers\VisitaAcsController;
use App\Http\Controllers\WhatsappConfigController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/ping', function () {
    return ['pong' => true];
});

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::get('/401', [AuthController::class, 'unauthorized'])->name('login');
Route::middleware('throttle:login')->post('/login', [AuthController::class, 'login']);


// Webhook do cron do cPanel: alertas de novos serviços do cidadão no e-SUS (chave ALERTAS_CRON_CHAVE)
Route::middleware('throttle:10,1')->get('/cron/alertas-esus', \App\Http\Controllers\AlertaEsusCronController::class);

// Rota pública para consulta da Queue por UUID
Route::post('/queues/log-location', [QueueController::class, 'storeLocationLog']);

// Consulta pública de resultado de exame (throttle: 10 req/min por IP)
Route::middleware('throttle:10,1')->post('/consulta-exame', [ConsultaPublicaController::class, 'consultar']);
// Denúncia pública de vigilância sanitária (sem login)
Route::middleware('throttle:denuncia-create')->post('/public/petitions', [DenunciaPublicaController::class, 'store']);
Route::middleware('throttle:denuncia-consulta')->post('/public/petitions/consulta', [DenunciaPublicaController::class, 'consultar']);
// Rotas antigas (links/clientes já em uso)
Route::middleware('throttle:denuncia-create')->post('/public/denuncias', [DenunciaPublicaController::class, 'store']);
Route::middleware('throttle:denuncia-consulta')->post('/public/denuncias/consulta', [DenunciaPublicaController::class, 'consultar']);
Route::middleware('throttle:10,1')->post('/consulta-exame/pdf/{protocolo}', [ConsultaPublicaController::class, 'downloadPdf']);

// Motivos de petição ativos (select do formulário público)
Route::get('/public/petition/reasons', [PeticaoMotivoController::class, 'publicIndex']);

// Transparência pública - Farmácia básica
Route::get('/public/pharmacy/medicines/daily', [MedicineTransparencyPublicController::class, 'daily']);
Route::get('/public/pharmacy/medicines/panel', [MedicineTransparencyPublicController::class, 'panel']);
Route::get('/public/pharmacy/medicines/monthly-acquisitions', [MedicineTransparencyPublicController::class, 'monthly']);
Route::get('/attendance/panel/state', [AttendanceController::class, 'panelState']);

// Painel público: qual página a rota /painel-publico exibe (configurada pelo admin)
Route::get('/public/painel-publico', [PainelPublicoController::class, 'show']);

// Painel de atendimento eSUS PEC — público (sala de espera)
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/public/painel-esus/validar-cnes', [PainelEsusController::class, 'validarCnes']);
    Route::get('/public/painel-esus/estado', [PainelEsusController::class, 'estado']);
});

// Pedido público de cadastro (flag cadastro.publico_habilitado; desligado = 404)
Route::middleware('throttle:cadastro-publico-leitura')->get('/public/cadastro/secretarias', [CadastroPublicoController::class, 'secretarias']);
Route::middleware('throttle:cadastro-publico-leitura')->get('/public/cadastro/desafio', [CadastroPublicoController::class, 'desafio']);
Route::middleware('throttle:cadastro-publico')->post('/public/cadastro', [CadastroPublicoController::class, 'store']);

// Ouvidoria pública (aberta quando o admin libera uma secretaria; sem login; secretaria validada no servidor)
Route::middleware('throttle:ouvidoria-leitura')->get('/public/ouvidoria/config', [\App\Http\Controllers\OuvidoriaConfigController::class, 'show']);
Route::middleware('throttle:ouvidoria-leitura')->get('/public/ouvidoria/opcoes', [\App\Http\Controllers\OuvidoriaPublicaController::class, 'opcoes']);
Route::middleware('throttle:ouvidoria-create')->post('/public/ouvidoria', [\App\Http\Controllers\OuvidoriaPublicaController::class, 'store']);
Route::middleware('throttle:ouvidoria-consulta')->post('/public/ouvidoria/consulta', [\App\Http\Controllers\OuvidoriaPublicaController::class, 'consultar']);

// Redefinição de senha (throttle: 3 req/min por IP)
Route::middleware('throttle:forgot-password')->post('/forgot-password', [PasswordResetController::class, 'sendLink']);
Route::middleware('throttle:5,1')->post('/reset-password', [PasswordResetController::class, 'reset']);

Route::group(['middleware' => ['auth:sanctum', 'session.idle', 'secretaria.active', 'route.pages']], function () {

    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/validate', [AuthController::class, 'validateToken']);
    Route::post('/session/activity', [AuthController::class, 'activity']);
    Route::post('/audit/page-view', [PageViewAuditController::class, 'store']);

    // Atendimento ao cliente por senha
    Route::post('/attendance/tickets', [AttendanceController::class, 'createTicket']);
    Route::get('/attendance/tickets', [AttendanceController::class, 'listTickets']);
    Route::get('/attendance/tickets/{id}', [AttendanceController::class, 'showTicket']);
    Route::patch('/attendance/tickets/{id}/cancel', [AttendanceController::class, 'cancelTicket']);
    Route::patch('/attendance/tickets/{id}/no-show', [AttendanceController::class, 'noShowTicket']);
    Route::get('/attendance/rooms-admin', [AttendanceController::class, 'roomsIndex']);
    Route::post('/attendance/rooms-admin', [AttendanceController::class, 'roomsStore']);
    Route::get('/attendance/rooms-admin/{id}', [AttendanceController::class, 'roomsShow']);
    Route::put('/attendance/rooms-admin/{id}', [AttendanceController::class, 'roomsUpdate']);
    Route::patch('/attendance/rooms-admin/{id}/inactivate', [AttendanceController::class, 'roomsInactivate']);
    Route::delete('/attendance/rooms-admin/{id}', [AttendanceController::class, 'roomsDestroy']);
    Route::get('/attendance/rooms', [AttendanceController::class, 'rooms']);
    Route::get('/attendance/attendants', [AttendanceController::class, 'attendants']);
    Route::get('/attendance/queue', [AttendanceController::class, 'queue']);
    Route::post('/attendance/queue/call-next', [AttendanceController::class, 'callNext']);
    Route::post('/attendance/queue/{ticketId}/call', [AttendanceController::class, 'callSpecific']);
    Route::get('/attendance/service/{ticketId}', [AttendanceController::class, 'serviceData']);
    Route::post('/attendance/service/{ticketId}/start', [AttendanceController::class, 'serviceStart']);
    Route::patch('/attendance/service/{ticketId}/notes', [AttendanceController::class, 'serviceNotes']);
    Route::post('/attendance/service/{ticketId}/finish', [AttendanceController::class, 'serviceFinish']);

    // Monitor APS — indicadores Portaria GM/MS 6.907/2025
    // audit.read removido: auditoria granular feita no frontend (1 VIEW por page load, 1 READ por filtro aplicado)
    // throttle 180/min: cada página dispara 4-7 consultas por troca de filtro (com retry no front)
    Route::prefix('monitor-aps')->middleware(['secretaria.only:saude', 'throttle:180,1', 'equipe.aps'])->group(function () {
        Route::get('/minhas-equipes', [MonitorApsController::class, 'minhasEquipes']);
        Route::prefix('indicadores')->group(function () {
            Route::get('/resumo', [MonitorApsController::class, 'resumo']);
            Route::get('/vinculo', [MonitorApsController::class, 'vinculo']);
            Route::get('/qualidade', [MonitorApsController::class, 'qualidade']);
            Route::get('/qualidade/{id}', [MonitorApsController::class, 'qualidadeIndicador']);
            Route::get('/repasse', [MonitorApsController::class, 'repasse']);
            Route::get('/historico', [MonitorApsController::class, 'historico']);
        });
        Route::prefix('visitas')->group(function () {
            Route::get('/', [VisitaAcsController::class, 'index']);    // por mês (granular)
            Route::get('/resumo', [VisitaAcsController::class, 'resumo']);   // totais + por_mes (quadrimestre)
            Route::get('/lista', [VisitaAcsController::class, 'lista']);    // paginado por quadrimestre
            Route::get('/mapa', [VisitaAcsController::class, 'mapa']);     // pins georreferenciados
            Route::get('/equipes', [VisitaAcsController::class, 'equipes']);  // equipes com ACS
            Route::get('/agentes', [VisitaAcsController::class, 'agentes']);  // stats por agente
            Route::get('/evolucao/anos', [VisitaAcsController::class, 'anosDisponiveis']);
            Route::get('/evolucao', [VisitaAcsController::class, 'evolucao']);
            Route::get('/responsabilidade', [VisitaAcsController::class, 'responsabilidade']);
            Route::get('/debug/{id}', [VisitaAcsController::class, 'showDebug'])->whereNumber('id');
            Route::get('/{id}', [VisitaAcsController::class, 'show'])->whereNumber('id');
        });
        Route::get('/config/status', [MonitorApsConfigController::class, 'status']);
        Route::get('/config/load', [MonitorApsConfigController::class, 'load']);
        Route::get('/config/equipes', [MonitorApsConfigController::class, 'equipes']);
        Route::middleware('admin')->group(function () {
            Route::post('/config/test', [MonitorApsConfigController::class, 'testar']);
            Route::post('/config/save', [MonitorApsConfigController::class, 'save']);
            Route::get('/config/explorar', [MonitorApsConfigController::class, 'explorar']);
        });
        Route::prefix('cidadaos')->group(function () {
            Route::get('/', [CidadaoAcsController::class, 'index']);
            Route::get('/agentes', [CidadaoAcsController::class, 'agentes']);
        });

    });

    // Painel de atendimento eSUS PEC — gestão de fila (autenticado)
    Route::prefix('painel-esus')->middleware('secretaria.only:saude')->group(function () {
        Route::get('/fila', [PainelEsusController::class, 'fila'])->middleware('equipe.aps');
        Route::get('/filtros', [PainelEsusController::class, 'filtros'])->middleware('equipe.aps');
        Route::get('/unidades', [PainelEsusController::class, 'unidades'])->middleware('equipe.aps');
        Route::get('/default-cnes', [PainelEsusController::class, 'defaultCnes'])->middleware('equipe.aps');
        Route::get('/statuses', [PainelEsusController::class, 'statuses']);
    });

    // Dashboard analítico — throttle: 120 req/min + controle de acesso por perfil
    Route::middleware('throttle:120,1')->group(function () {
        // Documentação da API: qualquer usuário autenticado (o menu depende da página /sistema/documentacao-api).
        Route::get('/docs-api', [ApiDocsController::class, 'index']);
        Route::get('/docs-api/openapi', [ApiDocsController::class, 'openapi']);
        Route::get('/docs-api/{slug}', [ApiDocsController::class, 'show'])->where('slug', '[a-z0-9-]+');
        Route::get('/dashboard/inicio', [DashboardController::class, 'inicio']);
        Route::get('/dashboard/atalhos', [DashboardAtalhoController::class, 'index']);
        Route::get('/dashboard/meus-atalhos', [UserAtalhoController::class, 'index']);
        Route::post('/dashboard/meus-atalhos', [UserAtalhoController::class, 'store']);
        Route::put('/dashboard/meus-atalhos/ordem', [UserAtalhoController::class, 'reordenar']);
        Route::delete('/dashboard/meus-atalhos/{id}', [UserAtalhoController::class, 'destroy']);
        Route::get('/dashboard/conformidades', [DashboardController::class, 'conformidades']);
        Route::get('/dashboard/laboratorio', [DashboardController::class, 'laboratorio'])->middleware('can:dashboard-laboratorio');
        Route::get('/dashboard/fila', [DashboardController::class, 'fila'])->middleware('can:dashboard-fila');
        Route::get('/dashboard/tfd', [DashboardController::class, 'tfd'])->middleware('can:dashboard-tfd');
        Route::get('/dashboard/farmacia', [DashboardController::class, 'farmacia']);
        Route::get('/dashboard/logs', [DashboardController::class, 'logs'])->middleware('can:dashboard-logs');
        Route::get('/dashboard/chat', [ChatController::class, 'dashboard'])
            ->middleware(['can:dashboard-chat', 'chat.access']);
        Route::get('/dashboard/vigilancia', [DashboardController::class, 'vigilancia']);
        Route::get('/dashboard/almoxarifado', [DashboardController::class, 'almoxarifado'])->middleware('can:dashboard-almoxarifado');
        Route::get('/dashboard/ordens-servico', [DashboardController::class, 'ordensServico'])->middleware('can:dashboard-os');
        Route::get('/dashboard/protocolos', [DashboardController::class, 'protocolos'])->middleware('can:dashboard-protocolos');
        Route::get('/dashboard/arquivo', [DashboardController::class, 'arquivo'])->middleware('can:dashboard-arquivo');
    });

    // Permissões do usuário logado
    Route::get('/auth/my-permissions', [AccessProfileController::class, 'myPermissions']);
    Route::get('/auth/secretarias', [AccessProfileController::class, 'mySecretarias']);
    Route::post('/users/presence/ping', [UserController::class, 'presence']);

    Route::prefix('chat')->middleware(['chat.access'])->group(function () {
        Route::get('/realtime-config', [ChatRealtimeConfigController::class, 'publicConfig']);
        Route::get('/users', [ChatController::class, 'users'])->middleware('throttle:chat-sync');
        Route::get('/conversations', [ChatController::class, 'conversations'])->middleware('throttle:chat-sync');
        Route::post('/conversations', [ChatController::class, 'startConversation']);
        Route::get('/conversations/{conversation}/messages', [ChatController::class, 'messages'])->middleware('throttle:chat-sync');
        Route::post('/conversations/{conversation}/messages', [ChatController::class, 'sendMessage'])
            ->middleware('throttle:chat-message');
        Route::post('/conversations/{conversation}/read', [ChatController::class, 'markRead'])->middleware('throttle:chat-sync');
        Route::delete('/conversations/{conversation}', [ChatController::class, 'deleteConversation']);
        Route::post('/conversations/{conversation}/typing', [ChatController::class, 'typing'])
            ->middleware('throttle:chat-typing');
        Route::delete('/messages', [ChatController::class, 'deleteMessages']);
        Route::delete('/messages/{message}', [ChatController::class, 'deleteMessage']);
        Route::post('/messages/{message}/delivered', [ChatController::class, 'markDelivered'])->middleware('throttle:chat-sync');
        Route::get('/attachments/{attachment}', [ChatController::class, 'attachment']);
        Route::get('/unread', [ChatController::class, 'unread'])->middleware('throttle:chat-sync');
        Route::post('/presence', [ChatController::class, 'presence'])->middleware('throttle:chat-presence');
    });

    // Configurações do laboratório
    Route::get('/laboratorio/config', [LabConfigController::class, 'show']);

    Route::prefix('almoxarifado')->group(function () {
        // Páginas de catálogo (páginas exatas variam pelo {type}: categorias/especies/unidades-medida/
        // fornecedores/localizacoes/secretarias) — checa acesso a QUALQUER uma delas para as rotas de escrita,
        // já que o tipo só é conhecido em runtime.
        $catalogPages = [
            '/almoxarifado/categorias',
            '/almoxarifado/especies',
            '/almoxarifado/unidades-medida',
            '/almoxarifado/fornecedores',
            '/almoxarifado/localizacoes',
            '/almoxarifado/secretarias',
        ];

        Route::get('/catalogos/{type}', [AlmoxarifadoCatalogController::class, 'index']);
        Route::middleware('page.permission:'.implode(',', $catalogPages))->group(function () {
            Route::post('/catalogos/{type}', [AlmoxarifadoCatalogController::class, 'store']);
            Route::put('/catalogos/{type}/{id}', [AlmoxarifadoCatalogController::class, 'update']);
            Route::delete('/catalogos/{type}/{id}', [AlmoxarifadoCatalogController::class, 'destroy']);
        });

        Route::get('/produtos/opcoes', [AlmoxarifadoProdutoController::class, 'options']);
        Route::get('/produtos', [AlmoxarifadoProdutoController::class, 'index']);
        Route::get('/produtos/{id}', [AlmoxarifadoProdutoController::class, 'show']);
        Route::middleware('page.permission:/almoxarifado/produtos')->group(function () {
            Route::post('/produtos', [AlmoxarifadoProdutoController::class, 'store']);
            Route::put('/produtos/{id}', [AlmoxarifadoProdutoController::class, 'update']);
            Route::delete('/produtos/{id}', [AlmoxarifadoProdutoController::class, 'destroy']);
        });

        Route::get('/estoque', [AlmoxarifadoEstoqueController::class, 'index']);
        Route::post('/estoque/movimentar', [AlmoxarifadoEstoqueController::class, 'movimentar'])
            ->middleware('page.permission:/almoxarifado/estoque');

        Route::get('/movimentacoes', [AlmoxarifadoMovimentacaoController::class, 'index']);

        Route::get('/requisicoes', [AlmoxarifadoRequisicaoController::class, 'index']);
        Route::get('/requisicoes/{id}', [AlmoxarifadoRequisicaoController::class, 'show']);
        Route::post('/requisicoes', [AlmoxarifadoRequisicaoController::class, 'store'])
            ->middleware('almoxarifado.permission:create');
        Route::patch('/requisicoes/{id}/status', [AlmoxarifadoRequisicaoController::class, 'updateStatus']);
        Route::get('/requisicoes/{id}/pdf', [AlmoxarifadoRequisicaoController::class, 'downloadPdf']);

        Route::get('/configuracoes', [AlmoxarifadoConfigController::class, 'show']);
        Route::put('/configuracoes', [AlmoxarifadoConfigController::class, 'update'])
            ->middleware('page.permission:/almoxarifado/configuracoes');
    });

    Route::middleware('admin')->group(function () {
        Route::put('/admin/painel-publico', [PainelPublicoController::class, 'update']);
        // Programação de mídia do Painel PSF (vídeos/imagens entre chamadas), por lado
        Route::get('/admin/painel-publico/lados', [\App\Http\Controllers\PainelPublicoMidiaController::class, 'lados']);
        Route::put('/admin/painel-publico/lados/{lado}', [\App\Http\Controllers\PainelPublicoMidiaController::class, 'atualizarLado'])->whereIn('lado', ['esquerda', 'direita']);
        Route::post('/admin/painel-publico/midias', [\App\Http\Controllers\PainelPublicoMidiaController::class, 'store']);
        Route::put('/admin/painel-publico/midias/ordem', [\App\Http\Controllers\PainelPublicoMidiaController::class, 'ordenar']);
        Route::patch('/admin/painel-publico/midias/{midia}', [\App\Http\Controllers\PainelPublicoMidiaController::class, 'update']);
        Route::delete('/admin/painel-publico/midias/{midia}', [\App\Http\Controllers\PainelPublicoMidiaController::class, 'destroy']);
        Route::get('/admin/ouvidoria/config', [\App\Http\Controllers\OuvidoriaConfigController::class, 'show']);
        Route::put('/admin/ouvidoria/config', [\App\Http\Controllers\OuvidoriaConfigController::class, 'update']);
        Route::post('/admin/ouvidoria/config/logo', [\App\Http\Controllers\OuvidoriaConfigController::class, 'enviarLogo']);
        Route::delete('/admin/ouvidoria/config/logo', [\App\Http\Controllers\OuvidoriaConfigController::class, 'removerLogo']);
        Route::get('/admin/dashboard-atalhos', [DashboardAtalhoController::class, 'adminIndex']);
        Route::post('/admin/dashboard-atalhos', [DashboardAtalhoController::class, 'store']);
        Route::put('/admin/dashboard-atalhos/{atalho}', [DashboardAtalhoController::class, 'update']);
        Route::delete('/admin/dashboard-atalhos/{atalho}', [DashboardAtalhoController::class, 'destroy']);
        Route::put('/laboratorio/config', [LabConfigController::class, 'update']);
        Route::get('/pharmacy/catalogs/{type}', [PharmacyCatalogAdminController::class, 'index']);
        Route::post('/pharmacy/catalogs/{type}', [PharmacyCatalogAdminController::class, 'store']);
        Route::put('/pharmacy/catalogs/{type}/{id}', [PharmacyCatalogAdminController::class, 'update']);
        Route::delete('/pharmacy/catalogs/{type}/{id}', [PharmacyCatalogAdminController::class, 'destroy']);
    });

    Route::prefix('whatsapp')->middleware('page.permission:/configuracoes/whatsapp')->group(function () {
        Route::get('/config', [WhatsappConfigController::class, 'show']);
        Route::post('/config', [WhatsappConfigController::class, 'update']);
        Route::get('/status', [WhatsappConfigController::class, 'status']);
        Route::get('/qrcode', [WhatsappConfigController::class, 'qrcode']);
        Route::post('/desconectar', [WhatsappConfigController::class, 'disconnect']);
        Route::post('/testar', [WhatsappConfigController::class, 'test']);
        Route::post('/enviar-teste', [WhatsappConfigController::class, 'sendTest']);
    });

    Route::prefix('email')->middleware('page.permission:/configuracoes/email')->group(function () {
        Route::get('/config', [EmailConfigController::class, 'show']);
        Route::post('/config', [EmailConfigController::class, 'update']);
        Route::post('/testar', [EmailConfigController::class, 'test']);
    });

    // Decisão sobre pedidos de cadastro: o controller limita a admin e gestor da secretaria do pedido (demais: 404).
    Route::prefix('cadastro-solicitacoes')->whereNumber('id')->group(function () {
        Route::get('/{id}', [\App\Http\Controllers\CadastroSolicitacaoController::class, 'show']);
        Route::post('/{id}/autorizar', [\App\Http\Controllers\CadastroSolicitacaoController::class, 'autorizar']);
        Route::post('/{id}/recusar', [\App\Http\Controllers\CadastroSolicitacaoController::class, 'recusar']);
    });

    Route::prefix('protocolos')->group(function () {
        Route::get('/', [ProtocolController::class, 'index']);
        Route::get('/caixa-entrada', [ProtocolController::class, 'inbox']);
        Route::get('/contadores', [ProtocolController::class, 'counts']);
        Route::get('/contexto-novo', [ProtocolController::class, 'creationContext']);
        Route::get('/usuarios-elegiveis', [ProtocolController::class, 'eligibleDestinationUsers']);
        Route::get('/tipos', [ProtocolTypeController::class, 'index']);
        Route::post('/tipos', [ProtocolTypeController::class, 'store'])->middleware('page.permission:/protocolo/tipos');
        Route::put('/tipos/{id}', [ProtocolTypeController::class, 'update'])->whereNumber('id')->middleware('page.permission:/protocolo/tipos');
        Route::delete('/tipos/{id}', [ProtocolTypeController::class, 'destroy'])->whereNumber('id')->middleware('page.permission:/protocolo/tipos');
        Route::get('/configuracoes', [ProtocolConfigController::class, 'show'])->middleware('page.permission:/protocolo/configuracoes');
        Route::put('/configuracoes', [ProtocolConfigController::class, 'update'])->middleware('page.permission:/protocolo/configuracoes');

        Route::get('/unidades-organizacionais', [ProtocolOrganizationalUnitController::class, 'index']);
        Route::post('/unidades-organizacionais', [ProtocolOrganizationalUnitController::class, 'store'])->middleware('page.permission:/protocolo/estrutura');
        Route::put('/unidades-organizacionais/{id}', [ProtocolOrganizationalUnitController::class, 'update'])->middleware('page.permission:/protocolo/estrutura');
        Route::delete('/unidades-organizacionais/{id}', [ProtocolOrganizationalUnitController::class, 'destroy'])->middleware('page.permission:/protocolo/estrutura');

        Route::get('/alertas', [ProtocolAlertController::class, 'index'])->middleware('page.permission:/protocolo/alertas,/sistema/alertas');
        Route::post('/alertas', [ProtocolAlertController::class, 'store'])->middleware('page.permission:/protocolo/alertas,/sistema/alertas');
        Route::put('/alertas/{id}', [ProtocolAlertController::class, 'update'])->middleware('page.permission:/protocolo/alertas,/sistema/alertas');
        Route::delete('/alertas/{id}', [ProtocolAlertController::class, 'destroy'])->middleware('page.permission:/protocolo/alertas,/sistema/alertas');
        Route::post('/alertas/{id}/restaurar', [ProtocolAlertController::class, 'restaurar'])->middleware('page.permission:/protocolo/alertas,/sistema/alertas');

        Route::post('/', [ProtocolController::class, 'store']);
        Route::get('/{id}', [ProtocolController::class, 'show'])->whereNumber('id');
        Route::put('/{id}', [ProtocolController::class, 'update'])->whereNumber('id');
        Route::post('/{id}/receber', [ProtocolController::class, 'receive'])->whereNumber('id');
        Route::post('/{id}/encaminhar', [ProtocolController::class, 'forward'])->whereNumber('id');
        Route::post('/{id}/comentarios', [ProtocolController::class, 'comment'])->whereNumber('id');
        Route::post('/{id}/encerrar', [ProtocolController::class, 'close'])->whereNumber('id');
        Route::post('/{id}/reabrir', [ProtocolController::class, 'reopen'])->whereNumber('id');
        Route::post('/{id}/devolver', [ProtocolController::class, 'returnToSender'])->whereNumber('id');
        Route::post('/{id}/kanban-status', [ProtocolController::class, 'moveFromKanban'])->whereNumber('id');
        Route::post('/{id}/anexos', [ProtocolController::class, 'attach'])->whereNumber('id');
        Route::get('/{id}/historico', [ProtocolController::class, 'historico'])->whereNumber('id');
        Route::get('/{id}/visualizacoes', [ProtocolController::class, 'visualizations'])->whereNumber('id');
        Route::get('/anexos/{attachment}/download', [ProtocolController::class, 'downloadAttachment'])->whereNumber('attachment');
    });

    // message_logs não têm secretaria: a lista é global, por isso só o administrador a vê.
    Route::get('/mensagens-enviadas', [\App\Http\Controllers\MessageLogController::class, 'index'])
        ->middleware('admin');

    Route::prefix('secretarias-admin')->controller(\App\Http\Controllers\SecretariaAdminController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::put('/{id}', 'update')->whereNumber('id');
        Route::delete('/{id}', 'destroy')->whereNumber('id');
    });

    Route::prefix('kanban')->group(function () {
        Route::get('/', [KanbanController::class, 'index']);
        Route::post('/', [KanbanController::class, 'store']);
        Route::put('/{id}', [KanbanController::class, 'update'])->whereNumber('id');
        Route::delete('/{id}', [KanbanController::class, 'destroy'])->whereNumber('id');
    });

    Route::prefix('documentos')->group(function () {
        Route::get('/', [DocumentController::class, 'index']);
        Route::post('/', [DocumentController::class, 'store']);
        Route::get('/configuracoes', [DocumentConfigController::class, 'show']);
        Route::put('/configuracoes', [DocumentConfigController::class, 'update']);
        Route::get('/tipos', [DocumentTypeController::class, 'index']);
        Route::post('/tipos', [DocumentTypeController::class, 'store']);
        Route::put('/tipos/{id}', [DocumentTypeController::class, 'update'])->whereNumber('id');
        Route::delete('/tipos/{id}', [DocumentTypeController::class, 'destroy'])->whereNumber('id');
        Route::get('/aprovacoes', [DocumentApprovalController::class, 'index']);
        Route::post('/aprovacoes/{id}/aprovar', [DocumentApprovalController::class, 'approve'])->whereNumber('id');
        Route::post('/aprovacoes/{id}/rejeitar', [DocumentApprovalController::class, 'reject'])->whereNumber('id');
        Route::get('/{id}/historico', [DocumentController::class, 'history'])->whereNumber('id');
        Route::get('/{id}', [DocumentController::class, 'show'])->whereNumber('id');
        Route::put('/{id}', [DocumentController::class, 'update'])->whereNumber('id');
        Route::delete('/{id}', [DocumentController::class, 'destroy'])->whereNumber('id');
        Route::get('/{id}/versoes', [DocumentController::class, 'versions'])->whereNumber('id');
        Route::post('/{id}/versoes', [DocumentController::class, 'uploadVersion'])->whereNumber('id');
        Route::delete('/{documentId}/versoes/{versionId}', [DocumentController::class, 'destroyVersion'])
            ->whereNumber('documentId')
            ->whereNumber('versionId');
        Route::get('/{documentId}/versoes/{versionId}/download', [DocumentController::class, 'downloadVersion'])
            ->whereNumber('documentId')
            ->whereNumber('versionId');
    });

    // Backup do banco de dados (somente admin)
    Route::middleware('admin')->group(function () {
        Route::get('/session/config', [\App\Http\Controllers\SessionConfigController::class, 'show']);
        Route::put('/session/config', [\App\Http\Controllers\SessionConfigController::class, 'update']);
        Route::get('/chat/config', [ChatRealtimeConfigController::class, 'show']);
        Route::put('/chat/config', [ChatRealtimeConfigController::class, 'update']);
        Route::patch('/chat/config/status', [ChatRealtimeConfigController::class, 'setActive']);
        Route::patch('/chat/config/chat-enabled', [ChatRealtimeConfigController::class, 'setChatEnabled']);
        Route::delete('/chat/config', [ChatRealtimeConfigController::class, 'destroy']);
        Route::post('/chat/config/test', [ChatRealtimeConfigController::class, 'test']);
        Route::get('/admin/backup/download', [BackupController::class, 'download']);
    });

    // Perfis de acesso: admin e gestor (o controller restringe o gestor ao que ele mesmo tem)
    Route::apiResource('access-profiles', AccessProfileController::class);

    // Auditoria + páginas do sistema (somente admin)
    Route::middleware('admin')->group(function () {
        Route::get('/audit-logs', [AuditLogController::class, 'index']);
        Route::get('/audit-logs/users', [AuditLogController::class, 'users']);
        Route::get('/system-pages', [SystemPageController::class, 'index']);
        Route::post('/system-pages', [SystemPageController::class, 'store']);
        Route::put('/system-pages/{id}', [SystemPageController::class, 'update']);
        Route::delete('/system-pages/{id}', [SystemPageController::class, 'destroy']);
        Route::get('/page-categories', [PageCategoryController::class, 'index']);
        Route::post('/page-categories', [PageCategoryController::class, 'store']);
        Route::put('/page-categories/{id}', [PageCategoryController::class, 'update']);
        Route::delete('/page-categories/{id}', [PageCategoryController::class, 'destroy']);
    });

    Route::middleware('throttle:editor-imagens')->post('/editor/imagens', [EditorImagemController::class, 'store']);

    Route::get('/system-notices', [SystemNoticeController::class, 'index']);
    Route::post('/system-notices', [SystemNoticeController::class, 'store']);
    Route::delete('/system-notices/{id}', [SystemNoticeController::class, 'destroy']);
    Route::get('/system-notices/active', [SystemNoticeController::class, 'active']);
    Route::post('/system-notices/{id}/views', [SystemNoticeController::class, 'recordView']);

    // sector
    Route::get('/sectors', [SectorController::class, 'getAll']);
    Route::post('/sector', [SectorController::class, 'insert']);
    Route::get('/sector/{id}', [SectorController::class, 'edit']);
    Route::put('/sector', [SectorController::class, 'update']);
    Route::delete('/sector/{id}', [SectorController::class, 'delete']);

    // letters
    Route::apiResource('letters', LetterController::class);
    Route::post('/letters/newLetter', [LetterController::class, 'createLetterAi'])->name('newLetter');
    Route::post('/letters/{letter}/protocol', [LetterController::class, 'createProtocolV2']);
    Route::get('/letters/{letter}/attachments', [LetterAttachmentController::class, 'index']);
    Route::post('/letters/{letter}/attachments', [LetterAttachmentController::class, 'store']);
    Route::get('/letters/{letter}/attachments/{attachment}/download', [LetterAttachmentController::class, 'download']);
    Route::delete('/letters/{letter}/attachments/{attachment}', [LetterAttachmentController::class, 'destroy']);

    // users — gestão restrita a admin e gestor (UserController::__construct); o gestor só alcança
    // usuários das suas secretarias e a rota é liberada pela página /users (config/route_permissions.php).
    Route::apiResource('users', UserController::class);
    Route::post('/users/presence/ping', [UserController::class, 'presence']);

    // Foto de usuário (cada um troca a própria; admin troca de qualquer um). Compartilhada com o cidadão de mesmo CPF.
    Route::get('/users/{user}/photo', [PessoaFotoController::class, 'showUser'])->whereNumber('user');
    Route::post('/users/{user}/photo', [PessoaFotoController::class, 'storeUser'])->whereNumber('user');
    Route::delete('/users/{user}/photo', [PessoaFotoController::class, 'destroyUser'])->whereNumber('user');

    // Equipes APS por usuário (admin)
    Route::middleware('admin')->group(function () {
        Route::get('/users/{user}/equipe-aps', [UserEquipeApsController::class, 'show']);
        Route::put('/users/{user}/equipe-aps', [UserEquipeApsController::class, 'update']);
    });

    // Acesso do PERFIL às filas por especialidade (admin)
    Route::middleware('admin')->group(function () {
        Route::get('/access-profiles/{accessProfile}/speciality-permissions', [AccessProfileSpecialityPermissionController::class, 'show'])->whereNumber('accessProfile');
        Route::put('/access-profiles/{accessProfile}/speciality-permissions', [AccessProfileSpecialityPermissionController::class, 'update'])->whereNumber('accessProfile');
    });

    // Models
    Route::apiResource('models', ModelController::class);

    // Clients
    Route::middleware('throttle:60,1')->group(function () {
        Route::get('/clients/buscar-cpf-cns', [ClientController::class, 'buscarPorCpfCns']);
        Route::get('/clients/select', [ClientController::class, 'select']);
        Route::get('/clients/{client}/historico', [ClientHistoryController::class, 'index'])->whereNumber('client');
        Route::middleware('admin')->group(function () {
            Route::get('/clients/duplicates', [ClientController::class, 'duplicateCandidates']);
            Route::delete('/clients/duplicates', [ClientController::class, 'destroyDuplicateCandidates']);
        });
        Route::get('/clients/{client}/photo', [PessoaFotoController::class, 'showClient'])->whereNumber('client');
        Route::post('/clients/{client}/photo', [PessoaFotoController::class, 'storeClient'])->whereNumber('client');
        Route::delete('/clients/{client}/photo', [PessoaFotoController::class, 'destroyClient'])->whereNumber('client');
        Route::apiResource('clients', ClientController::class);
        Route::get('/detailed-client-report', [ClientController::class, 'detailedClientReport']);
    });

    // Speciality
    Route::apiResource('specialities', SpecialityController::class);

    // Agendamento por sessoes da Fila
    Route::middleware('throttle:60,1')->group(function () {
        Route::post('/queue-treatment-plans/preview', [QueueTreatmentPlanController::class, 'preview']);
        Route::post('/queue-treatment-plans', [QueueTreatmentPlanController::class, 'store']);
        Route::get('/queue-treatment-plans', [QueueTreatmentPlanController::class, 'index']);
        Route::get('/queue-treatment-plans/{plan}', [QueueTreatmentPlanController::class, 'show']);
        Route::get('/queues/{queueId}/treatment-plan', [QueueTreatmentPlanController::class, 'forQueue'])->whereNumber('queueId');
        Route::put('/queue-treatment-sessions/{session}/reschedule', [QueueTreatmentSessionController::class, 'reschedule']);
        Route::put('/queue-treatment-sessions/{session}/complete', [QueueTreatmentSessionController::class, 'complete']);
    });

    // Cancelamento de plano de tratamento e devolucao a fila (admin)
    Route::middleware('admin')->group(function () {
        Route::put('/queue-treatment-plans/{plan}/cancel', [QueueTreatmentPlanController::class, 'cancel']);
    });

    // QueueCall
    Route::middleware('throttle:60,1')->group(function () {
        Route::get('/queues/specialities-options', [QueueController::class, 'specialityOptions']);
        Route::apiResource('queues', QueueController::class);
        Route::get('/queues/{queue}/attachments', [QueueAttachmentController::class, 'index']);
        Route::post('/queues/{queue}/attachments', [QueueAttachmentController::class, 'store']);
        Route::get('/queues/{queue}/attachments/{attachment}/download', [QueueAttachmentController::class, 'download']);
        Route::delete('/queues/{queue}/attachments/{attachment}', [QueueAttachmentController::class, 'destroy']);
    });

    // Logs de Erro
    Route::apiResource('errorlogs', ErrorLogController::class)->middleware('page.permission:/errorlogs');

    // IPs banidos (varredura de rotas)
    Route::middleware('admin')->prefix('banned-ips')->group(function () {
        Route::get('/', [\App\Http\Controllers\BannedIpController::class, 'index']);
        Route::post('/', [\App\Http\Controllers\BannedIpController::class, 'store']);
        Route::get('/settings', [\App\Http\Controllers\BannedIpController::class, 'settings']);
        Route::put('/settings', [\App\Http\Controllers\BannedIpController::class, 'updateSettings']);
        Route::delete('/{bannedIp}', [\App\Http\Controllers\BannedIpController::class, 'destroy'])->whereNumber('bannedIp');
    });

    //Trip
    Route::get('/trips/drivers-options', [TripController::class, 'drivers']);
    Route::post('/trips/avisar-motoristas', [TripController::class, 'avisarMotoristas']);
    Route::apiResource('trips', TripController::class);
    Route::post('/trips/{trip}/replicate', [TripController::class, 'replicate']);
    Route::post('/trips/{trip}/avisar-motorista', [TripController::class, 'avisarMotorista']);
    Route::get('/trip-schedule', [\App\Http\Controllers\TripScheduleController::class, 'index']);
    Route::post('/trip-schedule', [\App\Http\Controllers\TripScheduleController::class, 'store']);
    Route::post('/trip-schedule/send', [\App\Http\Controllers\TripScheduleController::class, 'send']);
    Route::put('/trip-schedule/{id}', [\App\Http\Controllers\TripScheduleController::class, 'update'])->whereNumber('id');
    Route::delete('/trip-schedule/{id}', [\App\Http\Controllers\TripScheduleController::class, 'destroy'])->whereNumber('id');
    Route::post('/trip-clients', [TripController::class, 'insertTripClient']);
    Route::patch('/confirm-trip-client/{client_id}', [TripController::class, 'confirmTripClient']);
    Route::patch('/unconfirm-trip-client/{client_id}', [TripController::class, 'unconfirmTripClient']);
    Route::delete('/trip-clients/{client_id}', [TripController::class, 'deleteTripClient']);
    Route::put('/trip-clients/{id}', [TripController::class, 'editTripClient']);

    // Rota para Veículos (Vehicle)
    Route::apiResource('vehicles', VehicleController::class);

    // Rota para Rotas (Route)
    Route::apiResource('routes', RouteController::class);

    // Rota para States
    Route::get('/states', [StateController::class, 'index']);

    // rota para logs do qrcode
    Route::get('/qrcode-logs', [QRCodeLogController::class, 'index']);

    //rota para portarias
    Route::apiResource('ordinances', OrdinanceController::class);
    Route::post('/ordinances/newOrdinance', [OrdinanceController::class, 'createOrdinanceAi'])->name('newOrdinance');
    Route::get('/ordinances/{ordinance}/attachments', [OrdinanceAttachmentController::class, 'index']);
    Route::post('/ordinances/{ordinance}/attachments', [OrdinanceAttachmentController::class, 'store']);
    Route::get('/ordinances/{ordinance}/attachments/{attachment}/download', [OrdinanceAttachmentController::class, 'download']);
    Route::delete('/ordinances/{ordinance}/attachments/{attachment}', [OrdinanceAttachmentController::class, 'destroy']);

    // Alvarás e Estabelecimentos (Vigilância Sanitária)
    // ATENCAO: rotas estaticas ANTES de apiResource para nao conflitar com {id}
    Route::get('/estabelecimentos/select', [EstabelecimentoController::class, 'select']);
    Route::get('/cnaes/select', [EstabelecimentoController::class, 'cnaesSelect']);
    Route::apiResource('estabelecimentos', EstabelecimentoController::class)->only(['index', 'show']);
    Route::middleware('page.permission:/estabelecimentos')->group(function () {
        Route::apiResource('estabelecimentos', EstabelecimentoController::class)->only(['store', 'update', 'destroy']);
    });
    Route::get('/alvaras/{id}/pdf', [AlvaraController::class, 'downloadPdf']);
    Route::apiResource('alvaras', AlvaraController::class)->only(['index', 'show']);
    Route::middleware('page.permission:/alvaras')->group(function () {
        Route::apiResource('alvaras', AlvaraController::class)->only(['store', 'update', 'destroy']);
    });

    // Ouvidoria interna (acesso por route_permissions.php; escopo por secretaria dentro do controller)
    Route::get('/ouvidoria', [\App\Http\Controllers\OuvidoriaController::class, 'index']);
    Route::get('/ouvidoria/destinatarios', [\App\Http\Controllers\OuvidoriaController::class, 'destinatarios']);
    Route::get('/ouvidoria/{id}', [\App\Http\Controllers\OuvidoriaController::class, 'show'])->whereNumber('id');
    Route::get('/ouvidoria/{id}/anexos/{anexoId}', [\App\Http\Controllers\OuvidoriaController::class, 'anexo'])->whereNumber(['id', 'anexoId']);
    Route::middleware('throttle:60,1')->group(function () {
        Route::post('/ouvidoria/{id}/dados-pessoais', [\App\Http\Controllers\OuvidoriaController::class, 'dadosPessoais'])->whereNumber('id');
        Route::post('/ouvidoria/{id}/responder', [\App\Http\Controllers\OuvidoriaController::class, 'responder'])->whereNumber('id');
        Route::post('/ouvidoria/{id}/status', [\App\Http\Controllers\OuvidoriaController::class, 'status'])->whereNumber('id');
        Route::post('/ouvidoria/{id}/encaminhar', [\App\Http\Controllers\OuvidoriaController::class, 'encaminhar'])->whereNumber('id');
        Route::post('/ouvidoria/{id}/comentarios', [\App\Http\Controllers\OuvidoriaController::class, 'comentar'])->whereNumber('id');
    });

    // Ordem de Serviço (acesso por route_permissions.php; regras de papel dentro dos controllers)
    Route::get('/ordens-servico/secretarias', [OrdemServicoController::class, 'secretarias']);
    Route::get('/ordens-servico/tecnicos', [OrdemServicoController::class, 'tecnicos']);
    Route::get('/ordens-servico', [OrdemServicoController::class, 'index']);
    Route::get('/ordens-servico/{id}', [OrdemServicoController::class, 'show'])->whereNumber('id');
    Route::get('/ordens-servico/{id}/pdf', [OrdemServicoController::class, 'pdf'])->whereNumber('id')->middleware('throttle:20,1');
    Route::get('/ordens-servico/{id}/fotos/{fotoId}', [OrdemServicoController::class, 'foto'])->whereNumber(['id', 'fotoId']);
    Route::middleware('throttle:60,1')->group(function () {
        Route::post('/ordens-servico', [OrdemServicoController::class, 'store']);
        Route::post('/ordens-servico/{id}/atribuir', [OrdemServicoController::class, 'atribuir'])->whereNumber('id');
        Route::post('/ordens-servico/{id}/encaminhar', [OrdemServicoController::class, 'encaminhar'])->whereNumber('id');
        Route::post('/ordens-servico/{id}/iniciar', [OrdemServicoController::class, 'iniciar'])->whereNumber('id');
        Route::post('/ordens-servico/{id}/concluir', [OrdemServicoController::class, 'concluir'])->whereNumber('id');
        Route::post('/ordens-servico/{id}/cancelar', [OrdemServicoController::class, 'cancelar'])->whereNumber('id');
        Route::post('/os-tipos', [OsTipoServicoController::class, 'store']);
        Route::put('/os-tipos/{id}', [OsTipoServicoController::class, 'update'])->whereNumber('id');
        Route::put('/os-configuracao', [OsTipoServicoController::class, 'salvarConfiguracao']);
    });
    Route::get('/os-tipos', [OsTipoServicoController::class, 'index']);
    Route::get('/os-configuracao', [OsTipoServicoController::class, 'configuracao']);

    // Iluminação pública (acesso por route_permissions.php)
    Route::get('/iluminacao/postes', [IluminacaoPosteController::class, 'index']);
    Route::get('/iluminacao/postes/{poste}', [IluminacaoPosteController::class, 'show']);
    Route::get('/iluminacao/postes/{poste}/historico', [IluminacaoPosteController::class, 'historico']);
    Route::get('/iluminacao/postes/{poste}/fotos/{foto}/download', [IluminacaoPosteFotoController::class, 'download']);
    Route::middleware(['page.permission:/iluminacao/cadastro', 'throttle:60,1'])->group(function () {
        Route::post('/iluminacao/postes', [IluminacaoPosteController::class, 'store']);
        Route::put('/iluminacao/postes/{poste}', [IluminacaoPosteController::class, 'update']);
        Route::post('/iluminacao/postes/{poste}/fotos', [IluminacaoPosteFotoController::class, 'store']);
        Route::delete('/iluminacao/postes/{poste}/fotos/{foto}', [IluminacaoPosteFotoController::class, 'destroy']);
    });
    Route::post('/iluminacao/postes/{poste}/desfecho', [IluminacaoDesfechoController::class, 'store'])
        ->middleware(['page.permission:/iluminacao/servico', 'throttle:60,1']);
    // Reabrir e excluir: a checagem de admin é feita no Request/controller.
    Route::post('/iluminacao/postes/{poste}/reabrir', [IluminacaoDesfechoController::class, 'reabrir'])->middleware('throttle:60,1');
    Route::delete('/iluminacao/postes/{poste}', [IluminacaoPosteController::class, 'destroy'])->middleware('throttle:60,1');

    // Fiscalizações (Vigilância Sanitária)
    Route::apiResource('fiscalizacoes', FiscalizacaoController::class)->only(['index', 'show'])
        ->parameters(['fiscalizacoes' => 'fiscalizacao']);
    Route::middleware('page.permission:/fiscalizacoes')->group(function () {
        Route::apiResource('fiscalizacoes', FiscalizacaoController::class)->only(['store', 'update', 'destroy'])
            ->parameters(['fiscalizacoes' => 'fiscalizacao']);
        Route::get('/fiscalizacoes/{fiscalizacao}/historico', [FiscalizacaoHistoricoController::class, 'index']);
        Route::get('/fiscalizacoes/{fiscalizacao}/attachments', [FiscalizacaoAttachmentController::class, 'index']);
        Route::get('/fiscalizacoes/{fiscalizacao}/attachments/{attachment}/download', [FiscalizacaoAttachmentController::class, 'download']);
        Route::post('/fiscalizacoes/{fiscalizacao}/attachments', [FiscalizacaoAttachmentController::class, 'store']);
        Route::delete('/fiscalizacoes/{fiscalizacao}/attachments/{attachment}', [FiscalizacaoAttachmentController::class, 'destroy']);
    });

    // Motivos de petição (admin ou quem tiver a página /peticao-motivos em Perfis)
    Route::apiResource('peticao-motivos', PeticaoMotivoController::class)
        ->except(['show'])
        ->parameters(['peticao-motivos' => 'motivo']);

    // Configuração da Vigilância Sanitária (somente admin)
    Route::middleware('admin')->group(function () {
        Route::get('/vigilancia/config', [VigilanciaConfigController::class, 'show']);
        Route::put('/vigilancia/config', [VigilanciaConfigController::class, 'update']);
        // Profissionais que recebem avisos por WhatsApp (nome + telefone)
        Route::apiResource('vigilancia/contatos-whatsapp', VigilanciaContatoWhatsappController::class)
            ->except(['show'])
            ->parameters(['contatos-whatsapp' => 'contato']);
    });

    // Pharmacy / medicines transparency
    Route::get('/pharmacy/medicines/select', [MedicineItemController::class, 'select']);
    Route::apiResource('medicines', MedicineItemController::class);
    Route::get('/pharmacy/medicines/daily-statuses', [MedicineDailyStatusController::class, 'index']);
    Route::post('/pharmacy/medicines/daily-statuses', [MedicineDailyStatusController::class, 'store']);
    Route::put('/pharmacy/medicines/daily-statuses/{id}', [MedicineDailyStatusController::class, 'update']);
    Route::delete('/pharmacy/medicines/daily-statuses/{id}', [MedicineDailyStatusController::class, 'destroy']);

    Route::get('/pharmacy/medicines/monthly-acquisitions', [MedicineMonthlyAcquisitionController::class, 'index']);
    Route::post('/pharmacy/medicines/monthly-acquisitions', [MedicineMonthlyAcquisitionController::class, 'store']);
    Route::put('/pharmacy/medicines/monthly-acquisitions/{id}', [MedicineMonthlyAcquisitionController::class, 'update']);
    Route::delete('/pharmacy/medicines/monthly-acquisitions/{id}', [MedicineMonthlyAcquisitionController::class, 'destroy']);

    Route::get('/pharmacy/medicines/publications', [MedicinePublicationController::class, 'index']);
    Route::post('/pharmacy/medicines/publications', [MedicinePublicationController::class, 'store']);
    Route::delete('/pharmacy/medicines/publications/{id}', [MedicinePublicationController::class, 'destroy']);
    Route::get('/pharmacy/medicines/compliance', [MedicineComplianceController::class, 'index']);
    Route::get('/pharmacy/medicines/stock-import/current-stock', [MedicineStockImportController::class, 'downloadCurrentStock']);
    Route::post('/pharmacy/medicines/stock-import', [MedicineStockImportController::class, 'store']);
    Route::get('/pharmacy/medicines/panel-settings', [MedicinePanelSettingController::class, 'show']);
    Route::put('/pharmacy/medicines/panel-settings', [MedicinePanelSettingController::class, 'update']);
    Route::get('/pharmacy/catalogs', [PharmacyCatalogController::class, 'index']);

    // Laboratório
    Route::prefix('laboratorio')->group(function () {
        // Categorias de exame
        Route::get('/categorias', [CategoriaExameController::class, 'index']);
        Route::post('/categorias', [CategoriaExameController::class, 'store']);
        Route::put('/categorias/{categoria}', [CategoriaExameController::class, 'update']);
        Route::delete('/categorias/{categoria}', [CategoriaExameController::class, 'destroy']);

        // Exames
        Route::apiResource('exames', ExameController::class);

        // Campos do exame
        Route::get('/exames/{exame}/campos', [ExameCampoController::class, 'index']);
        Route::post('/exames/{exame}/campos', [ExameCampoController::class, 'store']);
        Route::put('/exames/{exame}/campos/{campo}', [ExameCampoController::class, 'update']);
        Route::delete('/exames/{exame}/campos/{campo}', [ExameCampoController::class, 'destroy']);
        Route::patch('/exames/{exame}/campos/reordenar', [ExameCampoController::class, 'reordenar']);

        // Referências por campo
        Route::get('/campos/{campo}/referencias', [CampoReferenciaController::class, 'index']);
        Route::post('/campos/{campo}/referencias', [CampoReferenciaController::class, 'store']);
        Route::put('/campos/{campo}/referencias/{referencia}', [CampoReferenciaController::class, 'update']);
        Route::delete('/campos/{campo}/referencias/{referencia}', [CampoReferenciaController::class, 'destroy']);

        // Médicos solicitantes
        Route::get('/medicos', [MedicoSolicitanteController::class, 'index']);
        Route::post('/medicos', [MedicoSolicitanteController::class, 'store']);
        Route::put('/medicos/{medico}', [MedicoSolicitanteController::class, 'update']);
        Route::delete('/medicos/{medico}', [MedicoSolicitanteController::class, 'destroy']);

        // Pedidos de exame
        Route::apiResource('pedidos', PedidoExameController::class);
        Route::patch('/pedidos/{pedido}/status', [PedidoExameController::class, 'atualizarStatus']);

        // Agenda de coleta
        Route::get('/agenda', [AgendaColetaController::class, 'index']);

        // Resultados
        Route::post('/pedidos/{pedido}/resultado', [ResultadoExameController::class, 'store']);
        Route::get('/resultados/{resultado}', [ResultadoExameController::class, 'show']);
        Route::post('/resultados/{resultado}/campos', [ResultadoExameController::class, 'salvarCampos']);
        Route::post('/resultados/{resultado}/liberar', [ResultadoExameController::class, 'liberar']);
        Route::get('/resultados/{resultado}/pdf', [ResultadoExameController::class, 'downloadPdf']);
    });

    // Conformidade de Cidadãos — sync Sysdoc x e-SUS PEC
    Route::prefix('conformidade-cidadao')->middleware('secretaria.only:saude')->group(function () {
        Route::post('analisar', [ConformidadeCidadaoController::class, 'analisar']);
        Route::get('status/{job_id}', [ConformidadeCidadaoController::class, 'status']);
        Route::post('aplicar/{job_id}', [ConformidadeCidadaoController::class, 'aplicar']);
        Route::post('cancelar/{job_id}', [ConformidadeCidadaoController::class, 'cancelar']);
        Route::get('erros/{job_id}', [ConformidadeCidadaoController::class, 'erros']);
        Route::get('itens/{job_id}', [ConformidadeCidadaoController::class, 'itens']);
        Route::get('historico', [ConformidadeCidadaoController::class, 'historico']);
    });
});
