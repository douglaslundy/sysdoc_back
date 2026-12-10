<?php

namespace App\Services;

use App\Models\NotificationChannelConfig;
use App\Models\User;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;

class WhatsappEvolutionService
{
    public function __construct(private readonly HttpFactory $http)
    {
    }

    public function sendTextToUser(User $user, string $message, array $meta = []): array
    {
        $meta['user_id'] = $user->id;
        $number = $user->whatsappPhoneNumber();

        if (! $number) {
            $result = [
                'ok' => false,
                'error' => 'Usuário destinatário sem telefone cadastrado.',
            ];
            MessageLogger::log('whatsapp', trim((string) ($user->phone ?? '')) ?: '—', null, $message, $result, $meta);

            return $result;
        }

        return $this->sendTextToNumber($number, $message, $meta);
    }

    public function sendTextToNumber(string $number, string $message, array $meta = []): array
    {
        $result = $this->deliverText($number, $message);
        MessageLogger::log('whatsapp', $number, null, $message, $result, $meta);

        return $result;
    }

    private function deliverText(string $number, string $message): array
    {
        $config = NotificationChannelConfig::current('whatsapp');
        $instance = $this->resolveInstance($config);
        $baseUrl = $this->baseUrl($config);

        if (! $config->ativo || ! $instance || $baseUrl === '') {
            return [
                'ok' => false,
                'error' => 'Configuração do WhatsApp indisponível.',
            ];
        }

        $normalized = $this->normalizeBrazilianNumber($number);
        if (strlen((string) $normalized) < 10) {
            return [
                'ok' => false,
                'error' => 'Número de telefone inválido para envio.',
            ];
        }

        $real = $this->numeroReal($config, $instance, $normalized);
        $resultado = $this->postText($config, $instance, $real, $message);

        // Evolution recusou (ou a consulta do número real falhou): tenta a outra grafia do celular (com/sem o 9).
        if (! $resultado['ok']) {
            foreach (array_diff($this->variantesNono($real), [$real]) as $alternativo) {
                $retentativa = $this->postText($config, $instance, $alternativo, $message);
                if ($retentativa['ok']) {
                    \Illuminate\Support\Facades\Cache::put("whatsapp_numero_real:{$instance}:{$normalized}", $alternativo, now()->addDay());

                    return $retentativa;
                }
            }
        }

        return $resultado;
    }

    private function postText(NotificationChannelConfig $config, string $instance, string $number, string $message): array
    {
        try {
            $response = $this->request($config)->post("/message/sendText/{$instance}", [
                'number' => $number,
                'text' => $message,
                'textMessage' => ['text' => $message],
            ]);
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'error' => $e->getMessage(),
            ];
        }

        if ($response->successful()) {
            return [
                'ok' => true,
                'response' => $response->json(),
            ];
        }

        return [
            'ok' => false,
            'error' => $this->responseMessage($response),
            'response' => $response->json(),
        ];
    }

    /**
     * Grafias do mesmo celular brasileiro (55 + DDD + [9] + 8 dígitos): com e sem o nono dígito.
     * Outros números (fixo, estrangeiro) voltam como vieram.
     *
     * @return list<string>
     */
    private function variantesNono(string $numero): array
    {
        if (preg_match('/^55(\d{2})9(\d{8})$/', $numero, $m)) {
            return [$numero, "55{$m[1]}{$m[2]}"];
        }
        if (preg_match('/^55(\d{2})([6-9]\d{7})$/', $numero, $m)) {
            return [$numero, "55{$m[1]}9{$m[2]}"];
        }

        return [$numero];
    }

    private function request(NotificationChannelConfig $config)
    {
        $request = $this->http
            ->baseUrl(rtrim($this->baseUrl($config), '/'))
            ->acceptJson()
            ->timeout(25);

        $apiKey = $this->apiKey($config);
        if ($apiKey !== '') {
            $request = $request->withHeaders([
                'apikey' => $apiKey,
            ]);
        }

        return $request;
    }

    /**
     * Número como o WhatsApp o registrou: conta antiga pode estar sem o 9 (ex.: 553584297193) e o envio ao
     * número com 9 fica sem entrega, embora a Evolution responda sucesso. Pergunta à Evolution (cache de 1 dia);
     * se a consulta falhar ou o número não existir, envia como veio.
     */
    private function numeroReal(NotificationChannelConfig $config, string $instance, string $numero): string
    {
        $chave = "whatsapp_numero_real:{$instance}:{$numero}";
        if ($salvo = \Illuminate\Support\Facades\Cache::get($chave)) {
            return $salvo;
        }

        try {
            // Pergunta as duas grafias (com/sem o 9) e usa a que o WhatsApp confirma.
            $resposta = $this->request($config)->timeout(10)->post("/chat/whatsappNumbers/{$instance}", ['numbers' => $this->variantesNono($numero)]);
            foreach (collect($resposta->successful() ? (array) $resposta->json() : []) as $item) {
                $jid = (string) data_get($item, 'jid', '');
                if (data_get($item, 'exists') === true && preg_match('/^(\d{10,15})@s\.whatsapp\.net$/', $jid, $m)) {
                    \Illuminate\Support\Facades\Cache::put($chave, $m[1], now()->addDay());

                    return $m[1];
                }
            }
        } catch (\Throwable) {
            // Sem resposta da consulta: segue com o número informado.
        }

        return $numero;
    }

    private function normalizeBrazilianNumber(string $number): string
    {
        $normalized = preg_replace('/\D+/', '', trim((string) $number));

        if (strlen((string) $normalized) === 10 || strlen((string) $normalized) === 11) {
            return '55' . $normalized;
        }

        return (string) $normalized;
    }

    private function resolveInstance(NotificationChannelConfig $config): ?string
    {
        $instance = trim((string) data_get($config->configuracao, 'whatsapp_instance_name', ''));

        return $instance !== '' ? $instance : null;
    }

    private function baseUrl(NotificationChannelConfig $config): string
    {
        return trim((string) data_get($config->configuracao, 'whatsapp_base_url', ''));
    }

    private function apiKey(NotificationChannelConfig $config): string
    {
        return trim((string) data_get($config->configuracao, 'whatsapp_api_key', ''));
    }

    private function responseMessage(Response $response): string
    {
        return (string) (
            data_get($response->json(), 'message')
            ?: data_get($response->json(), 'response.message')
            ?: 'Erro ao enviar mensagem pelo WhatsApp.'
        );
    }
}
