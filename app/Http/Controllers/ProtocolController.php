<?php

namespace App\Http\Controllers;

use App\Http\Requests\AttachProtocolRequest;
use App\Http\Requests\CloseProtocolRequest;
use App\Http\Requests\CommentProtocolRequest;
use App\Http\Requests\EligibleProtocolUsersRequest;
use App\Http\Requests\ForwardProtocolRequest;
use App\Http\Requests\MoveProtocolKanbanRequest;
use App\Http\Requests\ReturnProtocolRequest;
use App\Http\Requests\StoreProtocolRequest;
use App\Http\Requests\UpdateProtocolRequest;
use App\Models\AccessProfile;
use App\Models\Protocol;
use App\Models\ProtocolAttachment;
use App\Models\ProtocolComment;
use App\Models\ProtocolConfig;
use App\Models\ProtocolMovement;
use App\Models\ProtocolNotification;
use App\Models\Scopes\CadastroProtocoloScope;
use App\Models\ProtocolOrganizationalUnit;
use App\Models\ProtocolUserUnit;
use App\Services\Protocol\UnitTree;
use App\Services\Secretarias\ActiveSecretaria;
use App\Services\Secretarias\SecretariaMembership;
use App\Models\ProtocolView;
use App\Models\User;
use App\Services\AuditService;
use App\Services\Kanban\ProtocolKanbanService;
use App\Services\SystemAlertService;
use App\Services\WhatsappEvolutionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProtocolController extends Controller
{
    private const VISUALIZATION_DEDUPLICATION_MINUTES = 30;

    // Movimentações de desfecho: quem já encaminhou/criou continua acompanhando o resultado.
    private const OUTCOME_ACTIONS = ['encerrado', 'reaberto', 'cancelado'];

    // "Concluído" na caixa de entrada. 'concluido' só permanece por segurança com dados legados.
    private const CONCLUDED_STATUSES = ['encerrado', 'concluido'];

    public function __construct(
        private readonly ProtocolKanbanService $kanbanService,
        private readonly WhatsappEvolutionService $whatsapp
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $query = $this->baseQuery($request->user())->withCount($this->activeAttachmentsCount())->withMax('movements as ultima_movimentacao_em', 'created_at');

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('numero', 'like', "%{$search}%")
                    ->orWhere('assunto', 'like', "%{$search}%")
                    ->orWhere('solicitante_nome', 'like', "%{$search}%")
                    ->orWhere('solicitante_documento', 'like', "%{$search}%")
                    ->orWhere('descricao', 'like', "%{$search}%");
            });
        }

        foreach (['status', 'prioridade', 'tipo'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, $request->input($field));
            }
        }

        if ($request->filled('responsavel_atual_id')) {
            $query->where('responsavel_atual_id', $request->integer('responsavel_atual_id'));
        }

        if ($request->filled('origem_unit_id')) {
            $query->where('origem_unit_id', $request->integer('origem_unit_id'));
        }

        if ($request->filled('destino_unit_id')) {
            $query->where('destino_unit_id', $request->integer('destino_unit_id'));
        }

        if ($request->filled('vencimento')) {
            $query->whereDate('prazo_atendimento', $request->date('vencimento'));
        }

        $perPage = max(1, min(100, (int) $request->input('per_page', 15)));

        return response()->json($query->paginate($perPage));
    }

    public function inbox(Request $request): JsonResponse
    {
        $query = $this->baseQuery($request->user())->withCount($this->activeAttachmentsCount())->withMax('movements as ultima_movimentacao_em', 'created_at')->when(! $this->isAdmin($request->user()), fn ($outer) => $outer->where(function ($q) use ($request) {
            $q->where('responsavel_atual_id', $request->user()?->id)
                ->orWhere('criado_por_id', $request->user()?->id);

            $unitIds = $this->visibleUnitIds($request->user());
            // Encaminhado a uma pessoa: so ela, quem criou e o admin veem (a unidade so ve sem destinatario).
            if ($unitIds) {
                $q->orWhere(function ($unit) use ($unitIds) {
                    $unit->whereNull('responsavel_atual_id')
                        ->where(fn ($u) => $u->whereIn('destino_unit_id', $unitIds)->orWhereIn('origem_unit_id', $unitIds));
                });
            }
            $this->orPedidosCadastroDoGestor($q, $request->user());
        }));

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        // Situação: abertos (padrão) = todos exceto concluídos; concluidos; todos.
        $situacao = $request->input('situacao', 'abertos');
        if ($situacao === 'concluidos') {
            $query->whereIn('status', self::CONCLUDED_STATUSES);
        } elseif ($situacao !== 'todos') {
            $query->whereNotIn('status', self::CONCLUDED_STATUSES);
        }

        if ($request->filled('prioridade')) {
            $query->where('prioridade', $request->input('prioridade'));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('numero', 'like', "%{$search}%")
                    ->orWhere('assunto', 'like', "%{$search}%")
                    ->orWhere('solicitante_nome', 'like', "%{$search}%");
            });
        }

        return response()->json($query->orderByDesc('novo')->orderByDesc('updated_at')->paginate(max(1, min(100, (int) $request->input('per_page', 15)))));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $protocol = Protocol::visiveis(request()->user())->with([
            'origemUnit:id,nome,tipo',
            'destinoUnit:id,nome,tipo',
            'responsavelAtual:id,name',
            'criadoPor:id,name',
            'movements.user:id,name',
            'comments.user:id,name',
            'attachments.user:id,name',
            'notifications.user:id,name',
        ])->find($id);

        if (! $protocol || ! $this->canView($protocol, $request->user())) {
            return response()->json(['message' => 'Protocolo não encontrado.'], 404);
        }

        if ($protocol->novo && $this->canAccess($protocol, $request->user())) {
            $protocol->update(['novo' => false]);
        }

        $this->recordVisualization(
            $protocol,
            $request->user(),
            $request->filled('view_session') ? Str::limit((string) $request->input('view_session'), 64, '') : null
        );

        $fresh = $protocol->fresh([
            'origemUnit:id,nome,tipo',
            'destinoUnit:id,nome,tipo',
            'responsavelAtual:id,name',
            'criadoPor:id,name',
            'movements.user:id,name',
            'comments.user:id,name',
            'attachments.user:id,name',
            'notifications.user:id,name',
        ]);
        $this->applyVisibilityWindow($fresh, $this->visibilityCutoff($fresh, $request->user()));

        return response()->json($this->withReturnInfo($fresh, $request->user()));
    }

    public function visualizations(int $id): JsonResponse
    {
        $protocol = Protocol::visiveis(request()->user())->find($id);
        if (! $protocol || ! $this->canView($protocol, request()->user())) {
            return response()->json(['message' => 'Protocolo não encontrado.'], 404);
        }

        $cutoff = $this->visibilityCutoff($protocol, request()->user());

        $views = ProtocolView::query()
            ->with(['user.equipeAps'])
            ->where('protocol_id', $protocol->id)
            ->when($cutoff, fn ($q) => $q->where(fn ($w) => $w
                ->where('visualized_at', '<=', $cutoff)
                ->orWhere(fn ($n) => $n->whereNull('visualized_at')->where('created_at', '<=', $cutoff))))
            ->orderByDesc('visualized_at')
            ->orderByDesc('id')
            ->get()
            ->map(function (ProtocolView $view) {
                $user = $view->user;
                $equipe = optional($user?->equipeAps->first())->no_equipe;

                return [
                    'id' => $view->id,
                    'protocol_id' => $view->protocol_id,
                    'user' => [
                        'id' => $user?->id,
                        'name' => $user?->name,
                    ],
                    'departamento' => $view->departamento ?: ($equipe ?: 'Sem equipe informada'),
                    'equipe' => $view->equipe ?: $equipe,
                    'visualized_at' => $view->visualized_at ?? $view->created_at,
                ];
            });

        return response()->json($views);
    }

    public function historico(int $id): JsonResponse
    {
        $protocol = Protocol::visiveis(request()->user())->with(['movements.user:id,name'])->find($id);
        if (! $protocol || ! $this->canView($protocol, request()->user())) {
            return response()->json(['message' => 'Protocolo não encontrado.'], 404);
        }

        $cutoff = $this->visibilityCutoff($protocol, request()->user());

        $historico = $protocol->movements
            ->when($cutoff, fn ($items) => $items->filter(fn (ProtocolMovement $m) => in_array($m->acao, self::OUTCOME_ACTIONS, true) || ($m->created_at && $m->created_at->lte($cutoff))))
            ->sortByDesc(fn (ProtocolMovement $movement) => $movement->created_at?->getTimestamp() ?? 0)
            ->values()
            ->map(function (ProtocolMovement $movement) {
                return [
                    'id' => $movement->id,
                    'acao' => $movement->acao,
                    'status_anterior' => $movement->status_anterior,
                    'status_novo' => $movement->status_novo,
                    'observacao' => $movement->observacao,
                    'dados' => $movement->dados,
                    'user' => [
                        'id' => $movement->user?->id,
                        'name' => $movement->user?->name,
                    ],
                    'created_at' => $movement->created_at,
                ];
            });

        return response()->json($historico);
    }

    public function store(StoreProtocolRequest $request): JsonResponse
    {
        $validated = $request->validated();

        // Admin em "Todas" informa a secretaria; os demais criam na ativa (nunca silencioso).
        $secretariaId = app(ActiveSecretaria::class)->forCreate($validated['secretaria_id'] ?? null);
        if (! $secretariaId) {
            return response()->json(['message' => 'Escolha a secretaria do protocolo.', 'errors' => ['secretaria_id' => ['Escolha a secretaria.']]], 422);
        }

        if ($recusa = $this->referenciasDeOutraSecretaria($secretariaId, $validated)) {
            return $recusa;
        }

        $user = $request->user();
        $statusInicial = $validated['status'] ?? 'novo';
        $visibilidades = $this->visibilidadesPermitidas($user);
        $visibilidade = $validated['visibility'] ?? (in_array('private', $visibilidades, true) ? 'private' : ($visibilidades[0] ?? 'private'));
        if (! in_array($visibilidade, $visibilidades, true)) {
            return response()->json(['message' => 'Você não tem permissão para cadastrar protocolo com esta visibilidade.', 'errors' => ['visibility' => ['Visibilidade não permitida para o seu usuário.']]], 403);
        }
        if (! $this->isAdmin($user)) {
            $regras = $user->protocolCreationRules();
            $tipos = $regras['types'];
            $statuses = $regras['statuses'];
            if (is_array($tipos) && ! in_array($validated['tipo'], $tipos, true)) {
                return response()->json(['message' => 'Você não tem permissão para cadastrar este tipo de protocolo.', 'errors' => ['tipo' => ['Tipo não permitido para o seu usuário.']]], 403);
            }
            if (is_array($statuses) && ! in_array($statusInicial, $statuses, true)) {
                return response()->json(['message' => 'Você não tem permissão para cadastrar protocolo com este status.', 'errors' => ['status' => ['Status não permitido para o seu usuário.']]], 403);
            }
        }

        $config = ProtocolConfig::current();
        $linkedOrigin = $this->linkedOriginUnit($user, $secretariaId) ?? $this->secretariaOriginUnit($secretariaId);
        $destinationUser = ! empty($validated['destino_user_id'])
            ? User::query()->where('active', true)->find($validated['destino_user_id'])
            : null;
        $destinationUnit = $this->resolveDestinationUnit($validated, $destinationUser);

        if (! $linkedOrigin && empty($validated['origem_unit_id'])) {
            return response()->json(['message' => 'Selecione a origem do protocolo.'], 422);
        }

        if (! $destinationUnit) {
            return response()->json(['message' => 'Selecione a secretaria de destino do protocolo.'], 422);
        }

        if (! $destinationUnit->ativo) {
            return response()->json(['message' => 'Selecione uma unidade de destino ativa.'], 422);
        }

        if (! empty($validated['destino_user_id']) && ! $destinationUser) {
            return response()->json(['message' => 'Selecione um usuário de destino ativo.'], 422);
        }

        // Perfil limitado precisa informar a unidade: sem ela o destino seria a secretaria inteira da pessoa.
        if (empty($validated['destino_unit_id']) && $user?->protocolDestinoUnitIds() !== null) {
            return response()->json(['message' => 'Selecione a unidade de destino.', 'errors' => ['destino_unit_id' => ['Selecione a unidade de destino.']]], 422);
        }
        if ($recusa = $this->destinoForaDoPerfil($user, $validated['destino_unit_id'] ?? null, $validated['destino_user_id'] ?? null)) {
            return $recusa;
        }

        // Só barra quando o usuário TEM lotação e ela é de outra secretaria.
        // Usuário sem lotação nenhuma pode ser escolhido: o protocolo fica na
        // secretaria informada e ele passa a ser o responsável.
        $destinationUserUnit = $destinationUser ? $this->linkedOriginUnit($destinationUser) : null;
        if ($destinationUserUnit && ! in_array($destinationUserUnit->id, $this->ancestorOrSelfIds($destinationUnit), true)) {
            return response()->json(['message' => 'O usuário de destino pertence a outra secretaria.'], 422);
        }

        $protocol = DB::transaction(function () use ($request, $validated, $config, $user, $linkedOrigin, $destinationUnit, $destinationUser, $secretariaId, $statusInicial, $visibilidade) {
            $protocol = Protocol::create([
                'secretaria_id' => $secretariaId,
                'numero' => Protocol::gerarNumero(),
                'assunto' => $validated['assunto'],
                'descricao' => $validated['descricao'] ?? null,
                'tipo' => $validated['tipo'],
                'status' => $statusInicial,
                'visibility' => $visibilidade,
                'prioridade' => $validated['prioridade'] ?? $config->default_priority ?? 'normal',
                'solicitante_tipo' => 'interno',
                'solicitante_nome' => $user?->name,
                'solicitante_documento' => $user?->cpf,
                'origem_unit_id' => $linkedOrigin?->id ?? $validated['origem_unit_id'],
                'destino_unit_id' => $destinationUnit->id,
                'responsavel_atual_id' => $destinationUser?->id,
                'criado_por_id' => $request->user()?->id,
                'prazo_atendimento' => now()->addDays((int) ($validated['prazo_dias'] ?? $config->default_due_days ?: 10))->toDateString(),
                'novo' => true,
                'vencido' => false,
            ]);

            $this->movimentar($protocol, 'criado', null, 'novo', $request->user()?->id, [
                'assunto' => $protocol->assunto,
                'tipo' => $protocol->tipo,
            ]);

            AuditService::record('CREATE', $protocol, null, $protocol->toArray());

            $this->kanbanService->sync($protocol, [
                ...($validated['kanban'] ?? []),
                'ativar' => true,
                'status' => $validated['kanban']['status'] ?? 'novo',
                'responsavel_id' => $validated['kanban']['responsavel_id'] ?? $destinationUser?->id,
            ], $request->user());

            return $protocol->load(['origemUnit', 'destinoUnit', 'responsavelAtual', 'criadoPor', 'kanbanTask.createdBy', 'kanbanTask.updatedBy', 'kanbanTask.responsavel']);
        });

        return response()->json($protocol, 201);
    }

    public function update(UpdateProtocolRequest $request, int $id): JsonResponse
    {
        $protocol = Protocol::visiveis(request()->user())->find($id);
        if (! $protocol || ! $this->canAccess($protocol, $request->user())) {
            return response()->json(['message' => 'Protocolo não encontrado.'], 404);
        }
        // Admin corrige protocolo de qualquer secretaria; os demais seguem a regra de membro.
        if (! $this->isAdmin($request->user()) && ($negado = $this->negarEscritaDeNaoMembro($protocol, $request->user()))) {
            return $negado;
        }

        $validated = $request->validated();
        if (! $this->isAdmin($request->user())) {
            unset($validated['status'], $validated['origem_unit_id']); // só admin corrige status e origem
        }
        if (! $this->podeMudarVisibilidade($request->user())) {
            unset($validated['visibility']);
        }

        // Mudar destino/responsável na edição segue a mesma regra do perfil que criar e encaminhar.
        // Só quando muda: a tela de edição reenvia o destino atual junto com os outros campos.
        $mudaUnidade = ! empty($validated['destino_unit_id']) && (int) $validated['destino_unit_id'] !== (int) $protocol->destino_unit_id;
        $mudaPessoa = ! empty($validated['destino_user_id']) && (int) $validated['destino_user_id'] !== (int) $protocol->responsavel_atual_id;
        if (($mudaUnidade || $mudaPessoa)
            && ($recusa = $this->destinoForaDoPerfil($request->user(), $validated['destino_unit_id'] ?? $protocol->destino_unit_id, $validated['destino_user_id'] ?? null))) {
            return $recusa;
        }

        if ($recusa = $this->referenciasDeOutraSecretaria((int) $protocol->secretaria_id, $validated)) {
            return $recusa;
        }

        if ($recusa = $this->responsavelInvalidoDeCadastro($protocol, $validated)) {
            return $recusa;
        }

        $old = $protocol->toArray();
        $protocolData = collect($validated)->except(['destino_user_id', 'kanban', 'prazo_dias'])->all();
        if ($protocol->tipo === CadastroProtocoloScope::TIPO) {
            unset($protocolData['tipo']); // o tipo do pedido de cadastro não muda (soltaria os dados pessoais do escopo)
        }
        if (! empty($validated['prazo_dias'])) {
            // Prazo em dias a partir de hoje; o banco guarda a data resultante.
            $protocolData['prazo_atendimento'] = now()->addDays((int) $validated['prazo_dias'])->toDateString();
        }
        if (array_key_exists('destino_user_id', $validated)) {
            $protocolData['responsavel_atual_id'] = $validated['destino_user_id'];
        }
        $protocol->update($protocolData);
        if (isset($validated['status']) && $validated['status'] !== $old['status']) {
            $this->movimentar($protocol, 'status_alterado', null, $validated['status'], $request->user()?->id, ['status_anterior' => $old['status']]);
        }
        if (isset($validated['visibility']) && $validated['visibility'] !== $old['visibility']) {
            $this->movimentar($protocol, 'visibilidade_alterada', null, null, $request->user()?->id, ['visibilidade_anterior' => $old['visibility'], 'visibilidade_nova' => $validated['visibility']]);
        }
        if (! empty($validated['kanban'])) {
            $this->kanbanService->sync($protocol, $validated['kanban'], $request->user());
        }
        AuditService::record('UPDATE', $protocol, $old, $protocol->fresh()->toArray());

        return response()->json($protocol->fresh()->load(['kanbanTask.createdBy', 'kanbanTask.updatedBy', 'kanbanTask.responsavel']));
    }

    /**
     * Origem e responsável do card ficam na secretaria do protocolo (o card é isolado). O DESTINO (unidade
     * ou usuário) pode ser de outra secretaria: é o encaminhamento entre secretarias.
     */
    private function referenciasDeOutraSecretaria(int $secretariaId, array $validated): ?JsonResponse
    {
        if (! empty($validated['origem_unit_id'])
            && (int) ProtocolOrganizationalUnit::withoutSecretaria()->whereKey($validated['origem_unit_id'])->value('secretaria_id') !== $secretariaId) {
            return response()->json(['message' => 'Unidade de origem de outra secretaria.', 'errors' => ['origem_unit_id' => ['Unidade de origem não pertence a esta secretaria.']]], 422);
        }

        $responsavelCard = $validated['kanban']['responsavel_id'] ?? null;
        if ($responsavelCard && ! SecretariaMembership::atende((int) $responsavelCard, $secretariaId)) {
            return response()->json(['message' => 'Usuário de outra secretaria.', 'errors' => ['kanban.responsavel_id' => ['Responsável do card deve ser desta secretaria.']]], 422);
        }

        return null;
    }

    /** Responsável de pedido de cadastro: só quem pode abrir o pedido (admin ou gestor da secretaria). */
    private function responsavelInvalidoDeCadastro(Protocol $protocol, array $validated): ?JsonResponse
    {
        if ($protocol->tipo !== CadastroProtocoloScope::TIPO) {
            return null;
        }
        $campos = ['destino_user_id' => $validated['destino_user_id'] ?? null, 'kanban.responsavel_id' => $validated['kanban']['responsavel_id'] ?? null];
        foreach (array_filter($campos) as $campo => $alvoId) {
            if (! CadastroProtocoloScope::pode(User::find($alvoId), $protocol->secretaria_id)) {
                return response()->json(['message' => 'Esse usuário não pode acessar o pedido de cadastro.', 'errors' => [$campo => ['Usuário sem acesso ao pedido.']]], 422);
            }
        }

        return null;
    }

    public function receive(Request $request, int $id): JsonResponse
    {
        $protocol = Protocol::visiveis(request()->user())->find($id);
        if (! $protocol) {
            return response()->json(['message' => 'Protocolo não encontrado.'], 404);
        }
        if (! $this->canReceive($protocol, $request->user())) {
            return response()->json(['message' => 'Você não é o destinatário deste protocolo.'], 403);
        }

        // Recebimento é único: quem já recebeu não precisa (nem consegue) receber de novo.
        if ($protocol->recebido_em && $protocol->responsavel_atual_id === $request->user()?->id) {
            return $this->protocolResponse($protocol->fresh(), $request);
        }

        return $this->applyAction($request, $id, 'recebido', function (Protocol $protocol) use ($request) {
            $protocol->update([
                'status' => 'recebido',
                'recebido_em' => now(),
                'responsavel_atual_id' => $request->user()?->id,
                'novo' => false,
            ]);
        });
    }

    public function forward(ForwardProtocolRequest $request, int $id): JsonResponse
    {
        $validated = $request->validated();

        $protocolo = Protocol::visiveis(request()->user())->find($id);
        if ($protocolo && $this->canAccess($protocolo, $request->user())) {
            if ($recusa = $this->referenciasDeOutraSecretaria((int) $protocolo->secretaria_id, $validated)) {
                return $recusa;
            }
            if ($recusa = $this->responsavelInvalidoDeCadastro($protocolo, $validated)) {
                return $recusa;
            }
            // Sem unidade nova, o protocolo segue na unidade atual: é ela que precisa ser permitida.
            if ($recusa = $this->destinoForaDoPerfil($request->user(), $validated['destino_unit_id'] ?? $protocolo->destino_unit_id, $validated['destino_user_id'] ?? null)) {
                return $recusa;
            }
        }

        return $this->applyAction($request, $id, 'encaminhado', function (Protocol $protocol) use ($request, $validated) {
            $protocol->update([
                'status' => 'encaminhado',
                'destino_unit_id' => $validated['destino_unit_id'] ?? $protocol->destino_unit_id,
                'responsavel_atual_id' => $validated['destino_user_id'] ?? null,
                'encaminhado_em' => now(),
                'recebido_em' => null,
                'novo' => false,
            ]);
            $this->movimentar($protocol, 'encaminhado', $protocol->origem_unit_id, 'encaminhado', $request->user()?->id, $validated);
        });
    }

    public function comment(CommentProtocolRequest $request, int $id): JsonResponse
    {
        $validated = $request->validated();

        return $this->applyAction($request, $id, 'comentado', function (Protocol $protocol) use ($request, $validated) {
            ProtocolComment::create([
                'protocol_id' => $protocol->id,
                'user_id' => $request->user()?->id,
                'tipo' => $validated['tipo'] ?? 'comentario',
                'conteudo' => $validated['conteudo'],
                'privado' => $validated['privado'] ?? false,
            ]);

            $this->movimentar($protocol, 'comentario', null, $protocol->status, $request->user()?->id, $validated);
        });
    }

    public function close(CloseProtocolRequest $request, int $id): JsonResponse
    {
        $validated = $request->validated();

        return $this->applyAction($request, $id, 'encerrado', function (Protocol $protocol) use ($request, $validated) {
            $protocol->update([
                'status' => 'encerrado',
                'encerrado_em' => now(),
                'justificativa_encerramento' => $validated['justificativa_encerramento'],
                'novo' => false,
            ]);
            $this->movimentar($protocol, 'encerrado', null, 'encerrado', $request->user()?->id, $validated);

            // Encerrar leva o card para a coluna Concluído do Kanban (criando-o se o protocolo ainda não tinha).
            $this->kanbanService->sync($protocol, [
                'ativar' => true,
                'id' => $protocol->kanbanTask?->id,
                'status' => 'concluido',
            ], $request->user());
        });
    }

    public function reopen(Request $request, int $id): JsonResponse
    {
        $config = ProtocolConfig::current();
        if (! $config->allow_reopen) {
            return response()->json(['message' => 'Reabertura desativada nas configurações.'], 422);
        }

        return $this->applyAction($request, $id, 'reaberto', function (Protocol $protocol) use ($request) {
            $protocol->update([
                'status' => 'reaberto',
                'reaberto_em' => now(),
                'novo' => true,
            ]);
            $this->movimentar($protocol, 'reaberto', null, 'reaberto', $request->user()?->id);

            // Protocolo reaberto não pode continuar na coluna Concluído do Kanban.
            $task = $protocol->kanbanTask;
            if ($task && $task->status === 'concluido') {
                $this->kanbanService->sync($protocol, ['ativar' => true, 'id' => $task->id, 'status' => 'novo'], $request->user());
            }
        });
    }

    public function returnToSender(ReturnProtocolRequest $request, int $id): JsonResponse
    {
        $validated = $request->validated();

        $protocol = Protocol::visiveis(request()->user())->find($id);
        if (! $protocol || ! $this->canAccess($protocol, $request->user())) {
            return response()->json(['message' => 'Protocolo não encontrado.'], 404);
        }

        $user = $request->user();
        if (! $this->isAdmin($user) && $protocol->responsavel_atual_id !== $user?->id) {
            return response()->json(['message' => 'Apenas o responsável atual pode devolver o protocolo.'], 403);
        }

        if (in_array($protocol->status, ['encerrado', 'cancelado'], true)) {
            return response()->json(['message' => 'Protocolo encerrado não pode ser devolvido.'], 422);
        }

        $senderUserId = $this->previousSenderUserId($protocol, $user);
        if (! $senderUserId || $senderUserId === $user?->id) {
            return response()->json(['message' => 'Não foi possível identificar um remetente anterior. Use "Encaminhar" para enviar a outro setor.'], 422);
        }

        $target = $this->resolveReturnTarget($senderUserId, $protocol);
        if (! $target['user_id'] && ! $target['unit_id']) {
            return response()->json(['message' => 'Não foi possível determinar um destinatário válido para a devolução.'], 422);
        }

        $previousStatus = $protocol->status;

        return $this->applyAction($request, $id, 'devolvido', function (Protocol $protocol) use ($request, $validated, $target, $previousStatus) {
            $fromUnitId = $protocol->destino_unit_id;

            $protocol->update([
                'status' => 'devolvido',
                'responsavel_atual_id' => $target['user_id'],
                'destino_unit_id' => $target['unit_id'] ?? $protocol->destino_unit_id,
                'devolvido_em' => now(),
                'recebido_em' => null,
                'justificativa_devolucao' => $validated['motivo'],
                'novo' => true,
            ]);

            $this->movimentar($protocol, 'devolvido', $fromUnitId, 'devolvido', $request->user()?->id, [
                'motivo' => $validated['motivo'],
                'observacao' => $validated['motivo'],
                'status_anterior' => $previousStatus,
                'devolvido_para_user_id' => $target['user_id'],
                'devolvido_para_unit_id' => $target['unit_id'],
            ]);
        });
    }

    /**
     * ID do usuário do último encaminhamento feito por outra pessoa que não o
     * usuário atual — é para ele que a devolução volta. Se ninguém além do
     * próprio usuário encaminhou, cai para quem criou o protocolo.
     */
    private function previousSenderUserId(Protocol $protocol, ?User $currentUser): ?int
    {
        $lastForward = ProtocolMovement::query()
            ->where('protocol_id', $protocol->id)
            ->where('acao', 'encaminhado')
            ->when($currentUser, fn ($q) => $q->where('user_id', '!=', $currentUser->id))
            ->orderByDesc('id')
            ->first();

        return $lastForward?->user_id ?? $protocol->criado_por_id;
    }

    /**
     * Resolve o destino concreto da devolução. Se o remetente ainda está ativo,
     * o protocolo volta com ele como responsável; se foi desativado, a devolução
     * é endereçada apenas à unidade dele — qualquer membro assume, espelhando o
     * fluxo de criação de protocolo.
     *
     * @return array{user_id: int|null, unit_id: int|null}
     */
    private function resolveReturnTarget(int $senderUserId, Protocol $protocol): array
    {
        $senderUser = User::find($senderUserId);
        $senderUnitId = $senderUser
            ? ($this->linkedOriginUnit($senderUser, (int) $protocol->secretaria_id)?->id ?? $protocol->origem_unit_id)
            : $protocol->origem_unit_id;

        return [
            'user_id' => ($senderUser && $senderUser->active) ? $senderUserId : null,
            'unit_id' => $senderUnitId,
        ];
    }

    public function attach(AttachProtocolRequest $request, int $id): JsonResponse
    {
        $validated = $request->validated();

        $protocol = Protocol::visiveis(request()->user())->find($id);
        if (! $protocol || ! $this->canAccess($protocol, $request->user())) {
            return response()->json(['message' => 'Protocolo não encontrado.'], 404);
        }
        if ($negado = $this->negarEscritaDeNaoMembro($protocol, $request->user())) {
            return $negado;
        }

        $file = $validated['arquivo'];
        $path = $file->store('protocolos', 'private');

        $attachment = ProtocolAttachment::create([
            'protocol_id' => $protocol->id,
            'user_id' => $request->user()?->id,
            'nome_original' => $file->getClientOriginalName(),
            'caminho' => $path,
            'mime_type' => $file->getMimeType(),
            'tamanho_bytes' => $file->getSize(),
            'descricao' => $validated['descricao'] ?? null,
            'ativo' => true,
        ]);

        $this->movimentar($protocol, 'anexo', null, $protocol->status, $request->user()?->id, ['attachment_id' => $attachment->id]);
        AuditService::record('ATTACH', $protocol, null, $attachment->toArray());

        return response()->json($attachment, 201);
    }

    public function downloadAttachment(Request $request, int $attachment): \Symfony\Component\HttpFoundation\BinaryFileResponse|JsonResponse
    {
        $attachmentModel = ProtocolAttachment::with('protocol')->find($attachment);
        if (! $attachmentModel || ! $attachmentModel->ativo || ! $attachmentModel->protocol || ! $this->canView($attachmentModel->protocol, $request->user())) {
            return response()->json(['message' => 'Anexo não encontrado.'], 404);
        }

        $cutoff = $this->visibilityCutoff($attachmentModel->protocol, $request->user());
        if ($cutoff && $attachmentModel->created_at && $attachmentModel->created_at->gt($cutoff)) {
            return response()->json(['message' => 'Anexo não encontrado.'], 404);
        }

        $disk = Storage::disk('private');
        if (! $disk->exists($attachmentModel->caminho)) {
            return response()->json(['message' => 'Arquivo do anexo não encontrado.'], 404);
        }

        return response()->download(
            $disk->path($attachmentModel->caminho),
            basename($attachmentModel->nome_original),
            ['Content-Type' => $attachmentModel->mime_type ?: 'application/octet-stream']
        );
    }

    public function counts(Request $request): JsonResponse
    {
        $query = $this->baseQuery($request->user())->where('novo', true);

        return response()->json([
            'novos' => $query->count(),
            'vence_em_breve' => (clone $query)->whereDate('prazo_atendimento', '<=', now()->addDays(3))->count(),
            'vencidos' => (clone $query)->whereDate('prazo_atendimento', '<', now())->count(),
            'recentes' => (clone $query)
                ->with(['origemUnit:id,nome,tipo', 'destinoUnit:id,nome,tipo', 'responsavelAtual:id,name'])
                ->limit(8)
                ->get(['id', 'numero', 'assunto', 'status', 'prioridade', 'prazo_atendimento', 'origem_unit_id', 'destino_unit_id', 'responsavel_atual_id', 'updated_at']),
        ]);
    }

    public function creationContext(Request $request): JsonResponse
    {
        $active = app(ActiveSecretaria::class);
        $origin = $this->linkedOriginUnit($request->user(), $active->isAll() ? null : $active->id())
            ?? $this->secretariaOriginUnit($active->isAll() ? null : $active->id());

        return response()->json([
            'requester' => [
                'id' => $request->user()?->id,
                'name' => $request->user()?->name,
                'document' => $request->user()?->cpf,
            ],
            'origin' => $origin,
            'origin_locked' => $origin !== null,
            // null = sem restrição; admin nunca é restrito.
            'allowed_types' => $request->user()?->protocolCreationRules()['types'],
            'allowed_statuses' => $request->user()?->protocolCreationRules()['statuses'],
            'allowed_visibilities' => $this->visibilidadesPermitidas($request->user()),
            'can_change_visibility' => $this->podeMudarVisibilidade($request->user()),
        ]);
    }

    /**
     * Usuarios que podem legitimamente ser escolhidos como destinatario
     * especifico de um protocolo (usado no "Novo Protocolo" e no "Encaminhar"):
     * precisa estar ativo e ter, pelo perfil, acesso a QUALQUER pagina do modulo
     * Protocolo (/protocolo, /protocolo/caixa-entrada, /protocolo/novo, ...) - do
     * contrario o protocolo fica endereçado a alguem que nunca vai conseguir
     * abrir a tela para ve-lo/recebe-lo. Basta uma pagina /protocolo* porque a
     * navegacao do frontend resolve o acesso ao modulo por prefixo de rota.
     *
     * Com unit_id, so entram usuarios COM LOTACAO ATIVA (protocol_user_units) nessa
     * unidade ou em qualquer subunidade dela (decisao do usuario: lista estrita;
     * quem nao esta lotado precisa ser cadastrado em /protocolo/estrutura). Sem
     * unit_id lista todos os elegiveis.
     */
    public function eligibleDestinationUsers(EligibleProtocolUsersRequest $request): JsonResponse
    {
                $allowedProfiles = AccessProfile::query()
            ->where('ativo', true)
            ->whereHas('pages', fn ($q) => $q->where('path', 'like', '/protocolo%')->where('ativo', true))
            ->pluck('slug');

        $ativa = app(ActiveSecretaria::class);
        $eligible = User::query()
            ->where('active', true)
            ->where(fn ($q) => $q->whereIn('profile', $allowedProfiles)->orWhere('profile', 'admin'))
            // Com unit_id a lista é a lotação da unidade (que pode ser de outra secretaria: protocolo entre secretarias).
            ->when(! $ativa->isAll() && ! $request->filled('unit_id'), fn ($q) => SecretariaMembership::filtrar($q, (int) $ativa->id()))
            ->when($request->filled('unit_id'), function ($q) use ($request) {
                $unitIds = UnitTree::withDescendantIds((int) $request->input('unit_id'));
                $q->whereIn('id', ProtocolUserUnit::query()
                    ->where('ativo', true)
                    ->whereIn('protocol_organizational_unit_id', $unitIds)
                    ->select('user_id'));
            })
            // Perfil com destinos limitados: só quem está lotado numa unidade permitida.
            ->when($request->user()?->protocolDestinoUnitIds(), fn ($q, $permitidas) => $q->whereIn('id', ProtocolUserUnit::withoutGlobalScopes()
                ->where('ativo', true)->whereIn('protocol_organizational_unit_id', $permitidas)->select('user_id')))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name]);

        return response()->json($eligible);
    }

    public function moveFromKanban(MoveProtocolKanbanRequest $request, int $id): JsonResponse
    {
        $validated = $request->validated();

        $protocol = Protocol::visiveis(request()->user())->with('kanbanTask')->find($id);
        if (! $protocol || ! $this->canAccess($protocol, $request->user())) {
            return response()->json(['message' => 'Protocolo não encontrado.'], 404);
        }
        if ($negado = $this->negarEscritaDeNaoMembro($protocol, $request->user())) {
            return $negado;
        }

        DB::transaction(function () use ($protocol, $validated, $request) {
            $old = $protocol->toArray();
            $previousStatus = $protocol->status;
            // A coluna "Concluído" do Kanban corresponde ao status único "encerrado" do protocolo.
            $protocolStatus = $validated['kanban_status'] === 'concluido' ? 'encerrado' : $validated['kanban_status'];

            // Concluir pelo Kanban é um encerramento: não exige justificativa (o botão Encerrar da
            // tela também manda um texto fixo), então registra uma padrão e alerta como "encerrado".
            $encerrando = $protocolStatus === 'encerrado' && $previousStatus !== 'encerrado';

            $protocol->update([
                'status' => $protocolStatus,
                'encerrado_em' => $protocolStatus === 'encerrado' ? ($encerrando ? now() : $protocol->encerrado_em) : null,
                'novo' => $protocolStatus === 'novo',
                ...($encerrando ? ['justificativa_encerramento' => 'Encerrado pelo Kanban.'] : []),
            ]);

            $this->movimentar($protocol, $encerrando ? 'encerrado' : 'movido_no_kanban', $protocol->origem_unit_id, $protocolStatus, $request->user()?->id, [
                'observacao' => $validated['observacao'] ?? null,
                'status_anterior' => $previousStatus,
                'origem' => 'kanban',
            ]);

            $this->kanbanService->sync($protocol, [
                'ativar' => true,
                'id' => $protocol->kanbanTask?->id,
                'status' => $validated['kanban_status'],
            ], $request->user());

            AuditService::record('MOVE_KANBAN', $protocol, $old, $protocol->fresh()->toArray());
        });

        return response()->json($protocol->fresh()->load([
            'origemUnit:id,nome,tipo',
            'destinoUnit:id,nome,tipo',
            'responsavelAtual:id,name',
            'criadoPor:id,name',
            'kanbanTask.createdBy:id,name',
            'kanbanTask.updatedBy:id,name',
            'kanbanTask.responsavel:id,name',
            'movements.user:id,name',
            'comments.user:id,name',
            'attachments.user:id,name',
        ]));
    }

    /** Contagem de anexos ativos (sem carregar os anexos) para o icone da listagem. */
    private function activeAttachmentsCount(): array
    {
        return ['attachments as attachments_count' => fn ($q) => $q->where('ativo', true)];
    }

    private function baseQuery(?User $user)
    {
        return Protocol::visiveis($user)
            ->with(['origemUnit:id,nome,tipo', 'destinoUnit:id,nome,tipo', 'responsavelAtual:id,name', 'criadoPor:id,name'])
            ->visiveisPara($user)
            ->orderByDesc('novo')
            ->orderByDesc('updated_at');
    }

    /** Gestor também enxerga os pedidos de cadastro das suas secretarias (o escopo global esconde dos demais). */
    private function orPedidosCadastroDoGestor($q, ?User $user): void
    {
        if ($user?->hasProfile('gestor')) {
            $q->orWhere(fn ($c) => $c->where('tipo', CadastroProtocoloScope::TIPO)
                ->whereIn('secretaria_id', CadastroProtocoloScope::secretariasDe($user)));
        }
    }

    private function visibleUnitIds(?User $user): array
    {
        if (! $user) {
            return [];
        }

        // Lotação só vale em unidade de secretaria do próprio usuário (ex-membro com lotação ativa não conta).
        return \App\Support\LotacaoPorSecretaria::unidadesValidas($user);
    }

    /** $secretariaId: só lotações de unidades dessa secretaria (admin em "Todas" pode ter lotação em várias). */
    private function linkedOriginUnit(?User $user, ?int $secretariaId = null): ?ProtocolOrganizationalUnit
    {
        if (! $user) {
            return null;
        }

        $links = ProtocolUserUnit::withoutGlobalScopes()
            ->with('unit.parent')
            ->where('user_id', $user->id)
            ->where('ativo', true)
            ->orderBy('id')
            ->get()
            ->filter(fn (ProtocolUserUnit $link) => ! $secretariaId || (int) $link->unit?->secretaria_id === $secretariaId);

        $directSecretaria = $links->first(fn (ProtocolUserUnit $link) => $link->unit?->tipo === 'secretaria');
        if ($directSecretaria?->unit) {
            return $directSecretaria->unit;
        }

        foreach ($links as $link) {
            $unit = $link->unit;
            while ($unit?->parent_id) {
                $unit->loadMissing('parent');
                $unit = $unit->parent;
                if ($unit?->tipo === 'secretaria') {
                    return $unit;
                }
            }
        }

        return $links->first()?->unit;
    }

    /** Sem vínculo de unidade (ex.: prestador), a origem é a unidade-secretaria da secretaria ativa, se for única. */
    private function secretariaOriginUnit(?int $secretariaId): ?ProtocolOrganizationalUnit
    {
        if (! $secretariaId) {
            return null;
        }
        $units = ProtocolOrganizationalUnit::withoutSecretaria()
            ->where('secretaria_id', $secretariaId)->where('tipo', 'secretaria')->where('ativo', true)->limit(2)->get();

        return $units->count() === 1 ? $units->first() : null;
    }

    /** @return array<int, int> id da unidade e de todas as unidades acima dela. */
    private function ancestorOrSelfIds(ProtocolOrganizationalUnit $unit): array
    {
        $ids = [];
        while ($unit && ! in_array($unit->id, $ids, true)) {
            $ids[] = $unit->id;
            $unit = $unit->parent_id ? ProtocolOrganizationalUnit::withoutSecretaria()->find($unit->parent_id) : null;
        }

        return $ids;
    }

    /** 422 quando o perfil do autor não permite o destino (ver ProtocolDestinoPolicy). */
    private function destinoForaDoPerfil(?User $autor, $unitId, $destinoUserId): ?JsonResponse
    {
        $negado = $autor ? \App\Services\Protocol\ProtocolDestinoPolicy::negar($autor, $unitId !== null ? (int) $unitId : null, $destinoUserId !== null ? (int) $destinoUserId : null) : null;

        return $negado ? response()->json(['message' => $negado['mensagem'], 'errors' => [$negado['campo'] => [$negado['mensagem']]]], 422) : null;
    }

    private function resolveDestinationUnit(array $validated, ?User $destinationUser): ?ProtocolOrganizationalUnit
    {
        if (! empty($validated['destino_unit_id'])) {
            // Destino pode ser de outra secretaria (protocolo entre secretarias): consulta sem o escopo.
            return ProtocolOrganizationalUnit::withoutSecretaria()->find($validated['destino_unit_id']);
        }

        if ($destinationUser) {
            return $this->linkedOriginUnit($destinationUser);
        }

        return null;
    }

    private function isAdmin(?User $user): bool
    {
        return (string) ($user?->profile ?? '') === 'admin';
    }

    /** Protocolo de outra secretaria em que o usuário já tramitou (recebeu, comentou, encaminhou). */
    private function participouEntreSecretarias(Protocol $protocol, ?User $user): bool
    {
        $ativa = app(ActiveSecretaria::class);
        if (! $user || $ativa->isAll() || (int) $protocol->secretaria_id === (int) $ativa->id()) {
            return false;
        }

        return \App\Support\ParticipacaoProtocolo::participa($protocol, (int) $user->id);
    }

    /** Visibilidades que o usuário pode escolher ao criar: admin as duas; os demais, o que o cadastro permite (padrão: só privado). */
    private function visibilidadesPermitidas(?User $user): array
    {
        return $user ? $user->protocolCreationRules()['visibilities'] : ['private'];
    }

    private function podeMudarVisibilidade(?User $user): bool
    {
        return (bool) $user?->protocolCreationRules()['can_change_visibility'];
    }

    /** Leitura: quem tem acesso ou o protocolo é público. Ações (receber, encaminhar...) seguem exigindo canAccess. */
    private function canView(Protocol $protocol, ?User $user): bool
    {
        return $protocol->visibility === 'public' || $this->canAccess($protocol, $user);
    }

    private function canAccess(Protocol $protocol, ?User $user): bool
    {
        if ($this->isAdmin($user)) {
            return true;
        }

        // Pedido de cadastro: só gestor da secretaria do pedido (responsável/criador/unidade não bastam).
        if ($protocol->tipo === CadastroProtocoloScope::TIPO) {
            return CadastroProtocoloScope::pode($user, $protocol->secretaria_id);
        }

        $unitIds = $this->visibleUnitIds($user);

        if ($protocol->responsavel_atual_id === $user?->id || $protocol->criado_por_id === $user?->id) {
            return true;
        }

        // Encaminhado a uma pessoa: a unidade deixa de ver (só a participação entre secretarias segue valendo);
        // sem destinatario, a unidade enxerga.
        if ($protocol->responsavel_atual_id !== null) {
            return $this->participouEntreSecretarias($protocol, $user);
        }

        return in_array($protocol->origem_unit_id, $unitIds, true)
            || in_array($protocol->destino_unit_id, $unitIds, true)
            || $this->participouEntreSecretarias($protocol, $user);
    }

    /**
     * Quem pode marcar o protocolo como recebido: precisa ser de fato o
     * destinatário (usuário atribuído, ou membro da unidade de destino
     * quando ainda não há usuário específico atribuído) — nunca quem
     * apenas criou/enviou o protocolo, mesmo que ele tenha visibilidade
     * ampla via canAccess().
     */
    private function canReceive(Protocol $protocol, ?User $user): bool
    {
        if ($this->isAdmin($user)) {
            return true;
        }

        if ($protocol->responsavel_atual_id) {
            return $protocol->responsavel_atual_id === $user?->id;
        }

        $unitIds = $this->visibleUnitIds($user);

        return in_array($protocol->destino_unit_id, $unitIds, true);
    }

    /** Membro = a secretaria ativa é a do protocolo (ou admin em "Todas"). Os demais só participam por encaminhamento. */
    private function ehMembro(Protocol $protocol): bool
    {
        $ativa = app(ActiveSecretaria::class);

        return $ativa->isAll() || (int) $protocol->secretaria_id === (int) $ativa->id();
    }

    /** Destinatário ATUAL: usuário destino, ou (sem usuário) membro da unidade destino de uma secretaria dele. */
    private function destinatarioAtual(Protocol $protocol, ?User $user): bool
    {
        if (! $user) {
            return false;
        }
        if ($protocol->responsavel_atual_id) {
            return (int) $protocol->responsavel_atual_id === (int) $user->id;
        }

        return $protocol->destino_unit_id && in_array((int) $protocol->destino_unit_id, \App\Support\LotacaoPorSecretaria::unidadesValidas($user), true);
    }

    /** Não-membro: só o destinatário atual age, e só em comentar/receber/encaminhar/encerrar. Passado ou outra ação: só leitura. */
    private function negarEscritaDeNaoMembro(Protocol $protocol, ?User $user, ?string $acao = null): ?JsonResponse
    {
        if ($this->ehMembro($protocol)) {
            return null;
        }
        if ($acao !== null && in_array($acao, ['recebido', 'encaminhado', 'comentado', 'encerrado'], true) && $this->destinatarioAtual($protocol, $user)) {
            return null;
        }

        return response()->json(['message' => 'Você só pode visualizar este protocolo.'], 403);
    }

    private function applyAction(Request $request, int $id, string $acao, \Closure $callback): JsonResponse
    {
        $protocol = Protocol::visiveis(request()->user())->find($id);
        if (! $protocol || ! $this->canAccess($protocol, $request->user())) {
            return response()->json(['message' => 'Protocolo não encontrado.'], 404);
        }
        if ($negado = $this->negarEscritaDeNaoMembro($protocol, $request->user(), $acao)) {
            return $negado;
        }

        DB::transaction(function () use ($protocol, $acao, $callback) {
            $old = $protocol->toArray();
            $callback($protocol);
            $protocol->refresh();
            AuditService::record(strtoupper($acao), $protocol, $old, $protocol->toArray());
        });

        return $this->protocolResponse($protocol->fresh(), $request);
    }

    private function protocolResponse(Protocol $protocol, Request $request): JsonResponse
    {
        $protocol->load([
            'origemUnit:id,nome,tipo',
            'destinoUnit:id,nome,tipo',
            'responsavelAtual:id,name',
            'criadoPor:id,name',
            'kanbanTask.createdBy:id,name',
            'kanbanTask.updatedBy:id,name',
            'kanbanTask.responsavel:id,name',
            'movements.user:id,name',
            'comments.user:id,name',
            'attachments.user:id,name',
            'notifications.user:id,name',
        ]);
        $this->applyVisibilityWindow($protocol, $this->visibilityCutoff($protocol, $request->user()));

        return response()->json($this->withReturnInfo($protocol, $request->user()));
    }

    /**
     * Quem já encaminhou/devolveu o protocolo e não está mais com ele só enxerga
     * o que aconteceu até o momento da saída. Retorna esse instante, ou null
     * quando o usuário não tem restrição (admin, ou detentor atual).
     */
    private function visibilityCutoff(Protocol $protocol, ?User $user): ?\Illuminate\Support\Carbon
    {
        if (! $user || $this->isAdmin($user)) {
            return null;
        }

        $isHolder = $protocol->responsavel_atual_id
            ? $protocol->responsavel_atual_id === $user->id
            : in_array($protocol->destino_unit_id, $this->visibleUnitIds($user), true);
        if ($isHolder) {
            return null;
        }

        return ProtocolMovement::query()
            ->where('protocol_id', $protocol->id)
            ->where('user_id', $user->id)
            ->whereIn('acao', ['encaminhado', 'devolvido'])
            ->orderByDesc('id')
            ->first()?->created_at;
    }

    private function applyVisibilityWindow(Protocol $protocol, ?\Illuminate\Support\Carbon $cutoff): void
    {
        if (! $cutoff) {
            return;
        }

        foreach (['movements', 'comments', 'attachments', 'notifications'] as $relation) {
            if ($protocol->relationLoaded($relation)) {
                $protocol->setRelation(
                    $relation,
                    $protocol->getRelation($relation)
                        ->filter(fn ($item) => ($relation === 'movements' && in_array($item->acao, self::OUTCOME_ACTIONS, true))
                            || ($item->created_at && $item->created_at->lte($cutoff)))
                        ->values()
                );
            }
        }
    }

    /**
     * Anexa ao payload do protocolo os campos que o frontend usa para decidir se
     * mostra a ação "Devolver ao remetente" e para quem a devolução iria.
     */
    private function withReturnInfo(Protocol $protocol, ?User $user): array
    {
        $senderUserId = $this->previousSenderUserId($protocol, $user);

        $podeDevolver = $this->canAccess($protocol, $user)
            && ($this->isAdmin($user) || $protocol->responsavel_atual_id === $user?->id)
            && ! in_array($protocol->status, ['encerrado', 'cancelado'], true)
            && $senderUserId
            && $senderUserId !== $user?->id;

        return $protocol->toArray() + [
            'pode_devolver' => (bool) $podeDevolver,
            'devolver_para' => $podeDevolver ? optional(User::find($senderUserId))->name : null,
        ];
    }

    private function movimentar(Protocol $protocol, string $acao, ?int $fromUnitId, ?string $statusNovo, ?int $userId, ?array $dados = null): void
    {
        ProtocolMovement::create([
            'protocol_id' => $protocol->id,
            'from_unit_id' => $fromUnitId,
            'to_unit_id' => $protocol->destino_unit_id,
            'from_user_id' => $protocol->responsavel_atual_id,
            'to_user_id' => $protocol->responsavel_atual_id,
            'acao' => $acao,
            'status_anterior' => $dados['status_anterior'] ?? $protocol->getOriginal('status'),
            'status_novo' => $statusNovo,
            'observacao' => $dados['observacao'] ?? null,
            'dados' => $dados,
            'user_id' => $userId,
        ]);

        // Alerta só na criação e em mudança de status; comentário e anexo (um por arquivo) não alertam.
        if (! $this->shouldAlert($acao, $dados['status_anterior'] ?? null, $statusNovo)) {
            return;
        }

        if (ProtocolConfig::current()->notify_internal) {
            ProtocolNotification::create([
                'protocol_id' => $protocol->id,
                'user_id' => $protocol->responsavel_atual_id,
                'canal' => 'interna',
                'titulo' => 'Protocolo atualizado',
                'mensagem' => "Protocolo {$protocol->numero} foi {$acao}.",
                'status_envio' => 'pendente',
                'dados' => $dados,
            ]);
        }

        if (ProtocolConfig::current()->notify_whatsapp) {
            $this->notifyWhatsapp($protocol, $acao, $userId, $dados);
        }

        // Alertas configurados em Alertas (módulo "protocolo"), ex.: aviso ao administrador.
        // Pedido de cadastro não dispara: o alerta pode ter destinatários que não podem ver o pedido.
        if ($protocol->tipo === CadastroProtocoloScope::TIPO) {
            return;
        }

        app(SystemAlertService::class)->dispatch(
            'protocolo',
            $acao === 'criado' ? 'protocolo_criado' : 'protocolo_status_alterado',
            ['protocol' => $protocol, 'actor' => $userId ? User::find($userId) : null]
        );
    }

    // Ações que mudam o status do protocolo (ou o criam) e, por isso, geram alerta.
    private const ALERT_ACTIONS = ['criado', 'encaminhado', 'encerrado', 'reaberto', 'devolvido', 'movido_no_kanban'];

    private function shouldAlert(string $acao, ?string $statusAnterior, ?string $statusNovo): bool
    {
        if (! in_array($acao, self::ALERT_ACTIONS, true)) {
            return false;
        }

        // Arrastar o card dentro da mesma coluna não muda o status.
        if ($acao === 'movido_no_kanban') {
            return $statusAnterior !== $statusNovo;
        }

        return true;
    }

    private const WHATSAPP_ACTION_LABELS = [
        'criado' => 'criado',
        'encaminhado' => 'encaminhado',
        'comentario' => 'recebeu um comentário',
        'encerrado' => 'encerrado',
        'reaberto' => 'reaberto',
        'devolvido' => 'devolvido',
        'anexo' => 'recebeu um anexo',
        'movido_no_kanban' => 'movido no kanban',
    ];

    /**
     * Avisa por WhatsApp o responsável atual e o criador do protocolo. Se forem a mesma
     * pessoa (ex.: devolução ao criador), sai uma única mensagem.
     */
    private function notifyWhatsapp(Protocol $protocol, string $acao, ?int $actorId, ?array $dados): void
    {
        $recipientIds = collect([$protocol->responsavel_atual_id, $protocol->criado_por_id])
            ->filter()
            ->unique()
            ->values();

        if ($recipientIds->isEmpty()) {
            return;
        }

        $actorName = $actorId ? User::query()->whereKey($actorId)->value('name') : null;
        $mensagem = \App\Services\Alerts\MensagemDoSistema::montar('protocolo', 'protocolo_whatsapp', [
            'protocolo_numero' => $protocol->numero,
            'protocolo_assunto' => $protocol->assunto,
            'protocolo_acao' => self::WHATSAPP_ACTION_LABELS[$acao] ?? $acao,
            'protocolo_por' => $actorName ? " por {$actorName}" : '',
            'protocolo_autor' => $actorName,
        ]);
        if (! $mensagem) {
            return; // desativada na tela Alertas
        }
        $texto = $mensagem['texto'];

        // Usuário inativo não recebe alerta.
        $users = User::query()->whereIn('id', $recipientIds)->where('active', true)->get()->keyBy('id');
        if ($protocol->tipo === CadastroProtocoloScope::TIPO) {
            // Só quem pode ver o pedido recebe o aviso (o texto leva o assunto, com o nome do solicitante).
            $users = $users->filter(fn ($u) => CadastroProtocoloScope::pode($u, $protocol->secretaria_id));
        }

        foreach ($recipientIds as $recipientId) {
            $recipient = $users->get($recipientId);
            if (! $recipient) {
                continue;
            }

            $notification = ProtocolNotification::create([
                'protocol_id' => $protocol->id,
                'user_id' => $recipient->id,
                'canal' => 'whatsapp',
                'titulo' => 'Protocolo atualizado',
                'mensagem' => $texto,
                'status_envio' => 'pendente',
                'dados' => $dados,
            ]);

            $meta = ['origem' => "protocolo:{$acao}", 'protocol_id' => $protocol->id];

            // Envio pelo WhatsApp (timeout de ate 25 s) fora da requisicao e da transacao.
            \App\Support\AfterResponse::run(function () use ($recipient, $notification, $texto, $meta) {
                $result = $this->whatsapp->sendTextToUser($recipient, $texto, $meta);

                $notification->update([
                    'status_envio' => $result['ok'] ? 'enviado' : 'erro',
                    'enviada_em' => $result['ok'] ? now() : null,
                    'erro' => $result['ok'] ? null : ($result['error'] ?? 'Erro ao enviar mensagem pelo WhatsApp.'),
                ]);
            });
        }
    }

    private function recordVisualization(Protocol $protocol, ?User $user, ?string $sessionKey = null): void
    {
        $visualizationQuery = ProtocolView::query()
            ->where('protocol_id', $protocol->id)
            ->where('user_id', $user?->id);

        if ($sessionKey) {
            $visualizationQuery->where('session_key', $sessionKey);
        } else {
            $visualizationQuery->where('visualized_at', '>=', now()->subMinutes(self::VISUALIZATION_DEDUPLICATION_MINUTES));
        }

        if ($visualizationQuery->exists()) {
            return;
        }

        ProtocolView::create([
            'protocol_id' => $protocol->id,
            'user_id' => $user?->id,
            'departamento' => $this->userDepartmentLabel($user),
            'equipe' => $this->userTeamLabel($user),
            'session_key' => $sessionKey,
            'visualized_at' => now(),
        ]);
    }

    private function userDepartmentLabel(?User $user): ?string
    {
        $user?->loadMissing('equipeAps');

        return optional($user?->equipeAps->first())->no_equipe;
    }

    private function userTeamLabel(?User $user): ?string
    {
        $user?->loadMissing('equipeAps');
        $equipe = $user?->equipeAps->first();

        return $equipe ? trim((string) ($equipe->no_equipe ?? $equipe->nu_ine ?? '')) : null;
    }
}
