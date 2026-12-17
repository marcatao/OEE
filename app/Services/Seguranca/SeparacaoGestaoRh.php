<?php

namespace App\Services\Seguranca;

use App\Models\Grupo;
use Illuminate\Support\Facades\DB;

/**
 * Gestão de RH separada por tela (17/12/2026): o perfil antigo `gestao_rh` não dá mais acesso. Este serviço (só pelo
 * comando `perfis:separar-gestao-rh`, à mão — migração nunca muda registros) dá a quem tinha o perfil antigo, no
 * usuário ou num grupo, os quatro perfis novos que somam o mesmo acesso de antes. Só ACRESCENTA: a linha/marca
 * `gestao_rh` fica como está (sem efeito) e o administrador tira depois, no cadastro, o que a pessoa não deve ter.
 */
class SeparacaoGestaoRh
{
    public const ANTIGO = 'gestao_rh';

    public const NOVOS = ['rh_integra', 'rh_cardapio', 'rh_biblioteca', 'rh_aniversariantes'];

    /** @return array{usuarios: list<object>, grupos: list<Grupo>} quem tem o perfil antigo (usuários e grupos) */
    public function plano(): array
    {
        $usuarios = DB::table('usuario_perfis')->join('usuarios', 'usuarios.id', '=', 'usuario_perfis.usuario_id')
            ->where('usuario_perfis.perfil', self::ANTIGO)->orderBy('usuarios.nome')
            ->get(['usuarios.id', 'usuarios.nome', 'usuarios.email', 'usuarios.ativo'])->all();
        $grupos = Grupo::query()->orderBy('nome')->get()
            ->filter(fn (Grupo $g) => in_array(self::ANTIGO, (array) ($g->perfis ?? []), true))->values()->all();

        return ['usuarios' => $usuarios, 'grupos' => $grupos];
    }

    /** @return array{usuarios: int, linhas: int, grupos: int} */
    public function executar(): array
    {
        $plano = $this->plano();
        $linhas = 0;
        DB::transaction(function () use ($plano, &$linhas) {
            foreach ($plano['usuarios'] as $u) {
                $atuais = DB::table('usuario_perfis')->where('usuario_id', (int) $u->id)->pluck('perfil')->all();
                foreach (array_diff(self::NOVOS, $atuais) as $perfil) {
                    DB::table('usuario_perfis')->insert(['usuario_id' => (int) $u->id, 'perfil' => $perfil, 'criado_em' => now(), 'criado_por_id' => null]);
                    $linhas++;
                }
            }
            foreach ($plano['grupos'] as $g) {
                $g->perfis = array_values(array_unique([...(array) $g->perfis, ...self::NOVOS]));
                $g->save();
            }
        });

        return ['usuarios' => count($plano['usuarios']), 'linhas' => $linhas, 'grupos' => count($plano['grupos'])];
    }
}
