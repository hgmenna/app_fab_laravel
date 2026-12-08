<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/** Cliente del protocolo del marcador común a todos los formatos; concentra conexión, autenticación, lotes y control de caché. */
class MarkerApi
{
    /**
     * Indica si la conexión del marcador tiene una dirección y configuración válidas.
     */
    public function configured(): bool
    {
        return $this->validConnection($this->connection());
    }

    /**
     * Valida el origen del marcador y las restricciones del piloto sin realizar conexiones de red.
     *
     * @param array $connection Configuración del origen y del acceso del marcador o piloto.
     */
    private function validConnection(array $connection): bool
    {
        $url = parse_url($connection['url']);

        if ($this->isPilot($connection) && (! preg_match('/^[a-f0-9]{64}$/D', $connection['key'])
            || ! preg_match('/^[1-9][0-9]*$/D', (string) $connection['tournament']))) {
            return false;
        }

        return isset($url['host']) && ! isset($url['user']) && ! isset($url['pass'])
            && ! isset($url['query']) && ! isset($url['fragment'])
            && (($url['scheme'] ?? null) === 'https' || (($url['scheme'] ?? null) === 'http' && app()->environment('local', 'testing')));
    }

    /**
     * Comprueba si la configuración del marcador permite operar sobre el torneo indicado.
     */
    public function availableFor(int $tournamentId): bool
    {
        $connection = $this->connection();

        return $this->validConnection($connection)
            && (! $this->isPilot($connection) || (int) $connection['tournament'] === $tournamentId);
    }

    /** @return array<string, string>|null */
    public function pilotClubOptions(): ?array
    {
        if (! $this->isPilot($this->connection())) {
            return null;
        }

        return collect(explode(',', (string) config('marker.pilot_clubs')))
            ->map(fn (string $code): string => Str::lower(trim($code)))
            ->filter(fn (string $code): bool => preg_match('/^[a-z0-9][a-z0-9-]{0,63}$/D', $code) === 1)
            ->mapWithKeys(fn (string $code): array => [$code => Str::headline($code)])
            ->all();
    }

    /**
     * Resuelve la conexión efectiva respetando configuración local, producción y piloto temporal.
     */
    private function connection(): array
    {
        $url = config('marker.url');
        if (blank($url)) {
            $productionHost = 'sistem.federacionargentinadebillar.org';
            if (app()->environment('production')
                || request()->getHost() === $productionHost
                || parse_url((string) config('app.url'), PHP_URL_HOST) === $productionHost) {
                $url = config('marker.production_url');
            } elseif (app()->environment('local')) {
                return ['url' => config('marker.local_url'), 'key' => '', 'tournament' => null];
            }
        }

        return MarkerPilot::current() ?? [
            'url' => (string) $url,
            'key' => (string) config('marker.pilot_key'),
            'tournament' => config('marker.pilot_tournament_id'),
        ];
    }

    /**
     * Identifica una conexión de piloto por su clave, torneo limitado o dominio temporal.
     *
     * @param array $connection Configuración del origen y del acceso del marcador o piloto.
     */
    private function isPilot(array $connection): bool
    {
        $host = parse_url($connection['url'], PHP_URL_HOST);

        return filled($connection['key']) || filled($connection['tournament'])
            || str_ends_with(strtolower((string) $host), '.trycloudflare.com');
    }

    /**
     * Ejecuta una operación del protocolo común usando la conexión validada del marcador.
     *
     * @param array $payload Cuerpo del protocolo remoto; no contiene decisiones de clasificación deportiva.
     */
    public function request(string $method, string $path, array $payload = [], ?string $token = null): array
    {
        $connection = $this->connection();
        if (! $this->validConnection($connection)) {
            throw new RuntimeException('Configurá la dirección del servidor de marcadores.');
        }

        return $this->send($connection['url'], $connection['key'], $method, $path, $payload, $token);
    }

    /**
     * Consulta partidas de cualquier formato mediante el protocolo común del marcador.
     *
     * @param array<string> $ids Identificadores externos; se deduplican y consultan en lotes de hasta 30.
     * @param string $token Acceso del club vinculado, limitado al torneo de origen.
     * @return array<array<string, mixed>> Puntajes y estados recibidos, sin aplicar reglas deportivas.
     * @throws RuntimeException Si la respuesta no contiene una lista de partidas.
     */
    public function matches(array $ids, string $token): array
    {
        $matches = [];
        foreach (array_chunk(array_values(array_unique($ids)), 30) as $chunk) {
            $query = implode('&', array_map(fn ($id) => 'id='.rawurlencode($id), $chunk));
            $data = $this->request('GET', '/matches?'.$query, token: $token);
            if (! is_array($data['matches'] ?? null)) {
                throw new RuntimeException('El marcador no devolvió las partidas.');
            }
            array_push($matches, ...$data['matches']);
        }

        return $matches;
    }

    /**
     * Comprueba que un puente de piloto responda correctamente antes de guardar su configuración.
     */
    public function verifyPilot(string $url, string $key): bool
    {
        return ($this->send($url, $key, 'GET', '/health', [], null)['ok'] ?? false) === true;
    }

    /**
     * Envía una asignación al marcador preservando su identificador para que el reintento no duplique la partida.
     *
     * @param array $payload Cuerpo del protocolo remoto; no contiene decisiones de clasificación deportiva.
     */
    private function send(string $baseUrl, string $key, string $method, string $path, array $payload, ?string $token): array
    {
        try {
            $client = Http::acceptJson()->asJson()->withoutRedirecting()->connectTimeout(2)->timeout(4);
            if ($key !== '') {
                $client = $client->withHeaders(['X-Marker-Pilot-Key' => $key]);
            }
            if ($token !== null) {
                $client = $client->withToken($token);
            }
            $url = rtrim($baseUrl, '/').'/api/v1/fab'.$path;
            if ($method === 'GET' && parse_url($path, PHP_URL_PATH) === '/matches') {
                // Each score read must reach the marker, including through hosting proxies.
                $client = $client->withHeaders(['Cache-Control' => 'no-cache, no-store', 'Pragma' => 'no-cache']);
                $url .= (str_contains($path, '?') ? '&' : '?').'_live='.Str::uuid();
            }
            $response = $method === 'GET' ? $client->get($url) : $client->post($url, $payload);
        } catch (ConnectionException) {
            throw new RuntimeException('El servidor de marcadores no respondió.');
        }

        $body = $response->json();
        if (! $response->successful() || ! is_array($body)) {
            throw new RuntimeException($response->clientError() && is_string($body['error'] ?? null)
                ? $body['error'] : 'El servidor de marcadores devolvió una respuesta inválida.');
        }

        return $body;
    }
}
