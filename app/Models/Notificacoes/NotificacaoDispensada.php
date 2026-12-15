<?php

namespace App\Models\Notificacoes;

use Illuminate\Database\Eloquent\Model;

/**
 * Item do sino que o usuário tirou da lista (pelo "X" = `excluida` ou abrindo o lugar dele = `aberta`), pelo id estável
 * de App\Services\Notificacoes\NotificacoesUsuario. Pedido do usuário em 15/12/2026.
 */
class NotificacaoDispensada extends Model
{
    public const MOTIVOS = ['excluida', 'aberta'];

    protected $table = 'notificacoes_dispensadas';

    public $timestamps = false;

    protected $fillable = ['usuario_id', 'notificacao_id', 'motivo', 'dispensada_em'];

    protected $casts = ['dispensada_em' => 'datetime'];
}
