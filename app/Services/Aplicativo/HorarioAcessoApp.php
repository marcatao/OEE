<?php

namespace App\Services\Aplicativo;

use App\Models\Calendario;
use App\Models\Manutencao\Mantenedor;
use App\Models\Operador;
use App\Models\Usuario;
use App\Services\Calendario\DiasUteis;
use App\Services\HorarioApontamento;
use App\Services\TurnosPessoa;
use Carbon\CarbonImmutable;

/**
 * Horário de acesso ao aplicativo (pedido do usuário em 12/12/2026) — regra ÚNICA do login, da troca do token e de
 * toda chamada da API do app:
 * - vale para quem tem cadastro ATIVO de operador (Produção › Operadores) ou de mantenedor (Ordens de serviço ›
 *   Mantenedores); administradores de área (ehAdmin) e quem não tem esses cadastros não têm limite;
 * - libera do início de cada turno − tolerância até o fim + tolerância (oee.app.tolerancia_horario_min, 120), só nos
 *   dias em que a pessoa trabalha pelo calendário (turnos que viram o dia contam no dia em que começam);
 * - dia com "Hora extra (dia todo)" no calendário da pessoa: liberado o dia inteiro;
 * - com dois cadastros, basta um liberar. Fora do horário o token é revogado (a sessão do app acaba) e o login recusado.
 * Antes de tudo, "Permite mobile" (usuarios.permite_app, Segurança › Usuários): sem a marca ninguém usa o app, nem
 * administrador (erro app_nao_liberado; os demais casos devolvem erro fora_do_horario).
 */
class HorarioAcessoApp
{
    public function __construct(private TurnosPessoa $turnos, private DiasUteis $diasUteis) {}

    /**
     * ate = até quando está liberado agora; libera_em = quando abre de novo (fora do horário); erro = código para a API.
     *
     * @return array{permitido: bool, limitado: bool, mensagem: ?string, ate: ?CarbonImmutable, libera_em: ?CarbonImmutable, erro: ?string}
     */
    public function avaliar(Usuario $usuario, ?CarbonImmutable $agora = null): array
    {
        if (! $usuario->permite_app) {
            return ['permitido' => false, 'limitado' => false, 'erro' => 'app_nao_liberado', 'ate' => null, 'libera_em' => null,
                'mensagem' => 'Seu usuário não está liberado para o aplicativo. Peça ao administrador para marcar '
                    .'"Permite mobile" no seu cadastro (Segurança › Usuários).'];
        }
        $agora ??= CarbonImmutable::now();
        $tolerancia = (int) config('oee.app.tolerancia_horario_min', 120);
        $cadastros = $this->cadastros($usuario);
        if ($tolerancia <= 0 || ! $cadastros || $usuario->ehAdmin()) {
            return ['permitido' => true, 'limitado' => false, 'mensagem' => null, 'ate' => null, 'libera_em' => null, 'erro' => null];
        }

        $fuso = HorarioApontamento::fuso();
        $hojeLocal = $agora->setTimezone($fuso)->startOfDay();
        $ate = null;
        $liberaEm = null;
        foreach ($cadastros as $c) {
            // Hora extra o dia todo no calendário dele: livre até a meia-noite.
            if ($this->horaExtra($c, $hojeLocal)) {
                $fimDoDia = $hojeLocal->addDay();
                $ate = $ate ? $ate->max($fimDoDia) : $fimDoDia;

                continue;
            }
            foreach ($this->turnos->turnosEmVolta($c, $agora) as $t) {
                $de = $t['de']->subMinutes($tolerancia);
                $fim = $t['ate']->addMinutes($tolerancia);
                if ($agora->greaterThanOrEqualTo($de) && $agora->lessThan($fim)) {
                    $ate = $ate ? $ate->max($fim) : $fim;
                } elseif ($de->greaterThan($agora)) {
                    $liberaEm = $liberaEm ? $liberaEm->min($de) : $de;
                }
            }
            // Amanhã com hora extra: abre à meia-noite.
            if ($this->horaExtra($c, $hojeLocal->addDay())) {
                $liberaEm = $liberaEm ? $liberaEm->min($hojeLocal->addDay()) : $hojeLocal->addDay();
            }
        }
        if ($ate) {
            return ['permitido' => true, 'limitado' => true, 'mensagem' => null, 'ate' => $ate->utc(), 'libera_em' => null, 'erro' => null];
        }

        $horas = intdiv($tolerancia, 60).($tolerancia % 60 ? ' h '.($tolerancia % 60).' min' : ' h');
        $mensagem = 'Fora do seu horário de trabalho: o aplicativo só abre do início ao fim do seu turno, com '.$horas
            .' de tolerância antes e depois.';
        if ($liberaEm) {
            $local = $liberaEm->setTimezone($fuso);
            $mensagem .= ' Libera de novo '.($local->isSameDay($agora->setTimezone($fuso)) ? 'hoje' : 'em '.$local->format('d/m'))
                .' às '.$local->format('H:i').'.';
        }
        $mensagem .= ' Hora extra o dia todo precisa estar marcada no calendário pelo administrador.';

        return ['permitido' => false, 'limitado' => true, 'mensagem' => $mensagem, 'ate' => null, 'libera_em' => $liberaEm?->utc(),
            'erro' => 'fora_do_horario'];
    }

    /** Dados para a API do app (horário de hoje). */
    public function paraApi(Usuario $usuario): array
    {
        $r = $this->avaliar($usuario);

        return [
            'limitado' => $r['limitado'],
            'permitido' => $r['permitido'],
            'ate' => $r['ate']?->toIso8601String(),
            'libera_em' => $r['libera_em']?->toIso8601String(),
            'mensagem' => $r['mensagem'],
            'erro' => $r['erro'] ?? null,
        ];
    }

    /** @return list<Operador|Mantenedor> cadastros ativos que limitam o horário */
    private function cadastros(Usuario $usuario): array
    {
        return [
            ...Operador::withoutGlobalScopes()->where('usuario_id', $usuario->id)->where('ativo', true)->get()->all(),
            ...Mantenedor::withoutGlobalScopes()->where('usuario_id', $usuario->id)->where('ativo', true)->get()->all(),
        ];
    }

    private function horaExtra(Operador|Mantenedor $quem, CarbonImmutable $dia): bool
    {
        $tipo = $this->diasUteis->tipoDoDia($quem->calendario_id ? (int) $quem->calendario_id : null, $dia->format('Y-m-d'));

        return $tipo !== null && (Calendario::TIPOS[$tipo]['acesso_livre'] ?? false);
    }
}
