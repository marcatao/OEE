<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\TemUnidade;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Operador de produção (Produção › Operadores, pedido do usuário em 12/12/2026): um USUÁRIO do portal com unidade,
 * calendário e até 3 turnos por dia — o mesmo formato do mantenedor (JornadaSemanal, DiasUteis). Só os operadores
 * ATIVOS daqui podem ser o operador responsável no apontamento de produção (App\Services\OperadorResponsavel), e a
 * responsabilidade acaba no fim do turno DELE. Desativado, nunca excluído.
 */
class Operador extends Model
{
    use Auditavel;
    use TemUnidade;

    protected $table = 'operadores';

    protected $fillable = ['unidade', 'usuario_id', 'nome', 'matricula', 'centro_custo', 'calendario_id',
        'jornada_inicio', 'jornada_fim', 'intervalo_min', 'dias_semana', 'horarios_semana', 'turnos_semana', 'ativo'];

    protected $attributes = ['unidade' => 'manutencao', 'jornada_inicio' => '06:00', 'jornada_fim' => '14:00',
        'intervalo_min' => 60, 'dias_semana' => '12345', 'ativo' => true];

    protected function casts(): array
    {
        return ['ativo' => 'boolean', 'intervalo_min' => 'integer'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function calendario(): BelongsTo
    {
        return $this->belongsTo(Calendario::class);
    }

    /** Nome exibido: o do login (Entra ID), senão o gravado no cadastro. */
    public function nomeExibicao(): string
    {
        return $this->usuario?->nome ?: (string) $this->nome;
    }

    /** Opera máquinas desta unidade? ("Todas" = qualquer uma; máquina "Todas" aceita qualquer operador.) */
    public function atendeUnidade(?string $unidade): bool
    {
        $unidade = (string) ($unidade ?: 'manutencao');

        return $this->unidade === 'ambos' || $unidade === 'ambos' || $this->unidade === $unidade;
    }
}
