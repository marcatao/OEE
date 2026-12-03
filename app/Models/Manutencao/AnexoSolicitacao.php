<?php

namespace App\Models\Manutencao;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Foto ou vídeo anexado na abertura da SS (disco privado "local"). Na aprovação vira anexo de uma interação da OS. */
class AnexoSolicitacao extends Model
{
    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = null;

    protected $table = 'ss_anexos';

    protected $fillable = ['solicitacao_id', 'usuario_id', 'nome', 'caminho', 'mime', 'tamanho'];

    public function solicitacao(): BelongsTo
    {
        return $this->belongsTo(SolicitacaoServico::class, 'solicitacao_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function ehImagem(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }

    public function ehVideo(): bool
    {
        return str_starts_with((string) $this->mime, 'video/');
    }

    /** 1536000 → "1,5 MB". */
    public function tamanhoLegivel(): string
    {
        $b = (int) $this->tamanho;

        return $b >= 1048576 ? number_format($b / 1048576, 1, ',', '.').' MB' : max(1, (int) round($b / 1024)).' KB';
    }
}
