<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class PainelPublicoMidia extends Model
{
    public const DISCO = 'public';

    protected $table = 'painel_publico_midias';

    protected $fillable = ['lado', 'ordem', 'tipo', 'url', 'arquivo', 'duracao_s', 'ativo'];

    protected $casts = ['ordem' => 'integer', 'duracao_s' => 'integer', 'ativo' => 'boolean'];

    protected $attributes = ['ativo' => true, 'duracao_s' => 10];

    protected static function booted(): void
    {
        static::deleting(function (self $midia) {
            if ($midia->arquivo) {
                Storage::disk(self::DISCO)->delete($midia->arquivo);
            }
        });
    }

    /** Endereço que a TV usa: arquivo enviado (URL pública do disco), ID do YouTube ou link de imagem. */
    public function src(): string
    {
        return $this->arquivo ? Storage::disk(self::DISCO)->url($this->arquivo) : (string) $this->url;
    }

    public function paraPublico(): array
    {
        return [
            'id' => $this->id,
            'tipo' => $this->tipo,
            'src' => $this->src(),
            'url' => $this->url,
            'arquivo' => $this->arquivo,
            'duracao_s' => (int) $this->duracao_s,
            'ordem' => (int) $this->ordem,
            'ativo' => (bool) $this->ativo,
        ];
    }

    /** ID de 11 caracteres de um link https do YouTube (watch, shorts, embed, youtu.be); null se não for. */
    public static function youtubeId(string $url): ?string
    {
        $partes = parse_url(trim($url));
        if (($partes['scheme'] ?? '') !== 'https') {
            return null;
        }
        $host = strtolower($partes['host'] ?? '');
        $caminho = $partes['path'] ?? '';
        $id = null;

        if ($host === 'youtu.be') {
            $id = ltrim($caminho, '/');
        } elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
            if ($caminho === '/watch') {
                parse_str($partes['query'] ?? '', $query);
                $id = $query['v'] ?? null;
            } elseif (preg_match('#^/(shorts|embed)/([^/]+)$#', $caminho, $m)) {
                $id = $m[2];
            }
        }

        return is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id) ? $id : null;
    }
}
