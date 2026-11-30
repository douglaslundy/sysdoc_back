<?php

namespace App\Http\Controllers;

use App\Support\AlertaCidadao;
use App\Http\Requests\AvisarMotoristasRequest;
use App\Http\Requests\ReplicateTripRequest;
use App\Http\Requests\TripClientRequest;
use App\Http\Requests\TripRequest;
use App\Models\Trip;
use App\Models\TripClient;
use App\Models\User;
use App\Services\WhatsappEvolutionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TripController extends Controller
{
    /**
     * Botão "Avisar motoristas": cada motorista com viagem AMANHÃ (na secretaria de quem clicou) recebe
     * uma mensagem de WhatsApp com todas as suas viagens do dia: hora, rota, veículo e pessoas.
     * Amanhã porque a lista do dia seguinte é fechada à tarde e o aviso sai logo depois.
     */
    public function avisarMotoristas(AvisarMotoristasRequest $request, WhatsappEvolutionService $whatsapp): JsonResponse
    {
        $amanha = now()->addDay();
        $viagens = Trip::with(['driver', 'vehicle', 'route'])
            ->withCount([
                'clients as passageiros_count' => fn ($q) => $q->whereNull('trip_clients.companion_of'),
                'clients as acompanhantes_count' => fn ($q) => $q->whereNotNull('trip_clients.companion_of'),
            ])
            ->whereDate('departure_date', $amanha->toDateString())
            ->whereNotNull('driver_id')
            ->orderBy('departure_time')
            ->get();

        $avisados = 0;
        $semTelefone = [];
        foreach ($viagens->groupBy('driver_id') as $doMotorista) {
            $motorista = $doMotorista->first()->driver;
            if (! $motorista) {
                continue;
            }
            if (! $motorista->whatsappPhoneNumber()) {
                $semTelefone[] = $motorista->name;
                continue;
            }

            // Formato pedido: data e nome em negrito (*...*), nome/rota/placa em maiúsculas, cada dado na sua linha
            // com linha em branco entre eles (WhatsApp no celular fica legível).
            $maiusculo = fn (?string $texto) => mb_strtoupper(trim((string) $texto), 'UTF-8');
            $blocos = [
                'SysDoc - Suas viagens de amanhã, *'.$amanha->format('d/m/Y').'*',
                '*'.$maiusculo($motorista->name).'*:',
            ];
            foreach ($doMotorista as $v) {
                $rota = $v->route
                    ? $maiusculo("{$v->route->origin}/{$v->route->origin_state} -> {$v->route->destination}/{$v->route->destination_state}")
                    : 'ROTA NÃO INFORMADA';
                $pessoas = $v->passageiros_count + $v->acompanhantes_count;
                $blocos[] = '- '.substr((string) $v->departure_time, 0, 5)." {$rota}";
                if ($v->vehicle?->license_plate) {
                    $blocos[] = 'veículo '.$maiusculo($v->vehicle->license_plate);
                }
                $blocos[] = "{$pessoas} ".($pessoas === 1 ? 'pessoa' : 'pessoas')
                    ." ({$v->passageiros_count} ".($v->passageiros_count === 1 ? 'passageiro' : 'passageiros')
                    ." + {$v->acompanhantes_count} ".($v->acompanhantes_count === 1 ? 'acompanhante' : 'acompanhantes').')';
            }

            $resultado = $whatsapp->sendTextToUser($motorista, implode("\n\n", $blocos), ['origem' => 'viagens:avisar_motoristas']);
            $avisados += ($resultado['ok'] ?? false) ? 1 : 0;
        }

        return response()->json(['avisados' => $avisados, 'viagens' => $viagens->count(), 'sem_telefone' => $semTelefone, 'data' => $amanha->toDateString()]);
    }

    /**
     * Lista mínima de motoristas ativos (id + nome) para preencher o select de
     * motorista no cadastro/edição de viagem. Qualquer usuário autenticado que
     * pode acessar o módulo de viagens (mesmo nível de acesso de /vehicles e
     * /routes) precisa disso — diferente de GET /users (dados completos de
     * usuário), que é restrito a admin.
     */
    public function drivers()
    {
        return User::query()
            ->where('active', true)
            ->where('is_driver', true)
            ->when(! app(\App\Services\Secretarias\ActiveSecretaria::class)->isAll(), fn ($q) => \App\Services\Secretarias\SecretariaMembership::filtrar($q, (int) app(\App\Services\Secretarias\ActiveSecretaria::class)->id()))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function index(Request $request)
    {
        $query = Trip::query();

        if ($request->has('year')) {
            $query->whereYear('departure_date', '=', $request->year);
        }
        if ($request->has('month')) {
            $query->whereMonth('departure_date', '=', $request->month);
        }
        if ($request->has('day')) {
            $query->whereDay('departure_date', '=', $request->day);
        }
        if ($request->has('date_begin')) {
            $query->whereDate('departure_date', '>=', $request->date_begin);
        }
        if ($request->has('date_end')) {
            $query->whereDate('departure_date', '<=', $request->date_end);
        }
        if ($request->has('date_begin') && ! $request->has('date_end')) {
            // Caso tenha apenas o 'date_begin'
            $query->whereDate('departure_date', '=', $request->date_begin);
        }
        if ($request->has('client_id')) {
            $query->whereHas('clients', function ($clientsQuery) use ($request) {
                $clientsQuery->where('clients.id', $request->client_id);
            });
        }

        $query->with(['driver', 'vehicle', 'route', 'clients']);

        if ($request->hasAny(['year', 'month', 'day', 'date_begin', 'date_end', 'client_id'])) {
            $trips = $query->orderBy('departure_date', 'asc')->get();
        } else {
            // Sem período nem cidadão: só as viagens mais recentes (teto), ainda em ordem crescente.
            $trips = $query->orderByDesc('departure_date')->orderByDesc('id')
                ->limit((int) config('pagination.legacy_cap', 500))
                ->get()
                ->sortBy('departure_date')
                ->values();
        }

        // Adicionar o campo is_ok com base na confirmação dos clientes
        $trips->transform(function ($trip) {
            // Se a viagem não tiver clientes, define is_ok como false
            if ($trip->clients->isEmpty()) {
                $trip->is_ok = false;
            } else {
                // Verifica se todos os clientes confirmaram
                $allConfirmed = $trip->clients->every(fn ($client) => (bool) $client->pivot->is_confirmed);
                $trip->is_ok = $allConfirmed;
            }

            return $trip;
        });

        return $trips;
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(TripRequest $request)
    {
        $trip = DB::transaction(function () use ($request) {
            $trip = Trip::create($request->all());

            return $trip->load('driver', 'route', 'vehicle', 'user', 'clients');
        });

        return response()->json(['status' => 'created', 'trip' => $trip], 201);
    }

    public function show($id)
    {
        return Trip::with(['driver', 'vehicle', 'route', 'clients'])->findOrFail($id);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function update(TripRequest $request, Trip $trip)
    {
        DB::transaction(function () use ($request, $trip) {
            $trip->update($request->only(['vehicle_id', 'driver_id', 'route_id', 'departure_date', 'departure_time', 'obs']));
            $trip->load('driver', 'route', 'vehicle', 'user', 'clients');
        });

        return response()->json(['status' => 'updated', 'trip' => $trip], 200);
    }

    public function replicate(ReplicateTripRequest $request, Trip $trip)
    {
        $trip->load('clients');

        $newTrips = DB::transaction(function () use ($request, $trip) {
            $created = [];

            foreach ($request->dates as $date) {
                $newTrip = Trip::create([
                    'secretaria_id' => $trip->secretaria_id,
                    'user_id' => auth()->id(),
                    'driver_id' => null,
                    'vehicle_id' => null,
                    'route_id' => $trip->route_id,
                    'departure_time' => null,
                    'departure_date' => $date,
                    'obs' => $trip->obs,
                ]);

                $novoId = []; // id antigo da trip_clients => id novo (para religar acompanhantes)
                foreach ($trip->clients->sortBy(fn ($c) => $c->pivot->person_type === 'passenger' ? 0 : 1) as $client) {
                    $novoId[$client->pivot->id] = TripClient::create([
                        'trip_id' => $newTrip->id,
                        'client_id' => $client->id,
                        'person_type' => $client->pivot->person_type,
                        'companion_of' => $client->pivot->companion_of ? ($novoId[$client->pivot->companion_of] ?? null) : null,
                        'phone' => $client->pivot->phone,
                        'departure_location' => $client->pivot->departure_location,
                        'destination_location' => $client->pivot->destination_location,
                        'time' => $client->pivot->time,
                        'is_confirmed' => false,
                    ])->id;
                }

                $created[] = $newTrip->load('driver', 'route', 'vehicle', 'user', 'clients');
            }

            return $created;
        });

        return response()->json(['status' => 'replicated', 'trips' => $newTrips], 201);
    }

    public function destroy($id)
    {
        $trip = Trip::findOrFail($id);
        $trip->delete();

        return response()->json(null, 204);
    }

    public function deleteTripClient($id)
    {
        $clienteRemovido = TripClient::whereKey($id)->value('client_id');
        $tripId = DB::transaction(function () use ($id) {
            $cli = TripClient::findOrFail($id);
            TripClient::where('companion_of', $cli->id)->delete(); // acompanhantes saem junto com o passageiro
            $cli->delete();

            return $cli->trip_id;
        });

        $trip = Trip::with(['driver', 'vehicle', 'route', 'clients'])->findOrFail($tripId);

        AlertaCidadao::disparar('cidadao_viagem_removido', $clienteRemovido);

        return response()->json(['status' => 'client deleted', 'trip' => $trip], 201);
    }

    public function insertTripClient(TripClientRequest $request)
    {
        $tripClient = DB::transaction(fn () => TripClient::create($request->all()));
        AlertaCidadao::disparar('cidadao_viagem_inserido', $tripClient->client_id);

        $trip = Trip::with(['driver', 'vehicle', 'route', 'clients'])->findOrFail($request->trip_id);

        return response()->json(['status' => 'created', 'trip_client' => $tripClient, 'trip' => $trip], 201);
    }

    public function editTripClient(TripClientRequest $request, $id)
    {
        $tripClient = DB::transaction(function () use ($request, $id) {
            $tripClient = TripClient::findOrFail($id);
            $tripClient->update($request->only([
                'person_type', 'phone', 'departure_location', 'destination_location', 'time',
            ]));

            return $tripClient;
        });

        $trip = Trip::with(['driver', 'vehicle', 'route', 'clients'])->findOrFail($tripClient->trip_id);

        return response()->json(['status' => 'updated', 'trip_client' => $tripClient, 'trip' => $trip], 200);
    }

    /**
     * Confirma a viagem de um cliente.
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function confirmTripClient($id)
    {
        // Busca o cliente na tabela trip_clients
        $tripClient = TripClient::find($id);

        if (! $tripClient) {
            return response()->json(['error' => 'Cliente não encontrado'], 404);
        }

        // Atualiza a coluna is_confirmed para true
        $tripClient->update(['is_confirmed' => true]);

        $trip = Trip::with(['driver', 'vehicle', 'route', 'clients'])->findOrFail($tripClient->trip_id);

        // Verificar se todos os clientes da viagem estão confirmados
        if (! $trip->clients->isEmpty()) {
            $allConfirmed = $trip->clients->every(fn ($client) => (bool) $client->pivot->is_confirmed);
            $trip->is_ok = $allConfirmed;
        } else {
            $trip->is_ok = false;
        }

        return response()->json(['message' => 'Viagem confirmada com sucesso', 'trip' => $trip], 200);
    }

    public function unconfirmTripClient($id)
    {
        // Busca o cliente na tabela trip_clients
        $tripClient = TripClient::find($id);

        if (! $tripClient) {
            return response()->json(['error' => 'Cliente não encontrado'], 404);
        }

        // Atualiza a coluna is_confirmed para false
        $tripClient->update(['is_confirmed' => false]);

        $trip = Trip::with(['driver', 'vehicle', 'route', 'clients'])->findOrFail($tripClient->trip_id);

        // return response()->json($array, 201);

        return response()->json(['message' => 'Confirmação de viagem revogada com sucesso', 'trip' => $trip], 200);
    }
}
