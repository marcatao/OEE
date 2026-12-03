<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Uma execução da sincronização com o Protheus. */
class Sincronizacao extends Model
{
    public $timestamps = false;

    protected $table = 'sincronizacoes';

    protected $fillable = ['chave', 'origem', 'disparo', 'usuario_id', 'iniciado_em', 'terminado_em', 'situacao',
        'lidos', 'novos', 'atualizados', 'ignorados', 'excluidos', 'mensagem', 'sinal_em', 'ultimo_recno'];

    protected function casts(): array
    {
        return ['iniciado_em' => 'datetime', 'terminado_em' => 'datetime', 'sinal_em' => 'datetime', 'ultimo_recno' => 'integer'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    public function duracaoSegundos(): ?int
    {
        return $this->terminado_em ? (int) $this->iniciado_em->diffInSeconds($this->terminado_em) : null;
    }

    /** Quanto a execução levou, para a tela: "45 s", "3 min 12 s", "1 h 05 min" (null = ainda não terminou). */
    public function duracaoTexto(): ?string
    {
        $s = $this->duracaoSegundos();
        if ($s === null) {
            return null;
        }
        if ($s < 60) {
            return $s.' s';
        }
        if ($s < 3600) {
            return intdiv($s, 60).' min'.($s % 60 ? ' '.($s % 60).' s' : '');
        }

        return intdiv($s, 3600).' h '.str_pad((string) intdiv($s % 3600, 60), 2, '0', STR_PAD_LEFT).' min';
    }
}
