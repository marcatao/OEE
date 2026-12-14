<?php

namespace App\Services\Portaria;

use App\Models\Portaria\Motorista;
use App\Models\Portaria\VeiculoMotorista;
use App\Models\Usuario;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Regra única do cadastro de motoristas da Portaria (pedido do usuário em 30/11/2026): RG + nome, e UM OU MAIS
 * veículos (descrição + placa). Não repete RG (sem diferença de pontos, traços e maiúsculas), placa no padrão antigo
 * (ABC1234) ou Mercosul (ABC1D23) — carreta pode ter duas, separadas por "/" —, veículo tirado da lista é desativado
 * (nunca excluído). Na nota fiscal, o motorista e o veículo escolhidos preenchem os campos de texto da PORT007.
 */
class CadastroMotoristas
{
    public const TAMANHO = 50; // mesmo tamanho dos campos da PORT007

    public static function normalizar(?string $valor): string
    {
        return preg_replace('/[^A-Z0-9]/', '', mb_strtoupper(trim((string) $valor)));
    }

    /** Placa antiga ou Mercosul; carreta com duas placas separadas por "/". */
    public static function placaValida(?string $placa): bool
    {
        $partes = array_filter(array_map('trim', explode('/', (string) $placa)), fn ($p) => $p !== '');

        return $partes !== [] && collect($partes)->every(fn ($p) => (bool) preg_match('/^[A-Z]{3}[0-9][A-Z0-9][0-9]{2}$/', self::normalizar($p)));
    }

    /** Placa no formato de exibição: maiúsculas, sem espaços sobrando ("ABC-1234", "ABC1D23", "EFW3692/DPC9444"). */
    public static function formatarPlaca(string $placa): string
    {
        return implode('/', array_map(fn ($p) => preg_replace('/\s+/', '', mb_strtoupper(trim($p))), explode('/', $placa)));
    }

    /**
     * Cria ou altera o motorista com os veículos. $veiculos = lista de ['id' => ?, 'veiculo' => ..., 'placa' => ...]
     * (os que ficarem de fora são desativados).
     *
     * @throws ValidationException
     */
    public function salvar(?Motorista $motorista, array $dados, array $veiculos, ?Usuario $por = null): Motorista
    {
        $rg = trim((string) ($dados['rg'] ?? ''));
        $nome = preg_replace('/\s+/', ' ', trim((string) ($dados['nome'] ?? '')));
        $erros = [];
        if (self::normalizar($rg) === '') {
            $erros['rg'] = 'Informe o RG do motorista.';
        } elseif (mb_strlen($rg) > self::TAMANHO) {
            $erros['rg'] = 'O RG tem no máximo '.self::TAMANHO.' caracteres.';
        } elseif (Motorista::where('rg_normalizado', self::normalizar($rg))->when($motorista, fn ($q) => $q->whereKeyNot($motorista->id))->exists()) {
            $erros['rg'] = 'Já existe motorista cadastrado com este RG.';
        }
        if ($nome === '') {
            $erros['nome'] = 'Informe o nome do motorista.';
        } elseif (mb_strlen($nome) > self::TAMANHO) {
            $erros['nome'] = 'O nome tem no máximo '.self::TAMANHO.' caracteres.';
        }

        $lista = [];
        $placas = [];
        foreach (array_values($veiculos) as $i => $v) {
            $descricao = preg_replace('/\s+/', ' ', trim((string) ($v['veiculo'] ?? '')));
            $placa = trim((string) ($v['placa'] ?? ''));
            if ($descricao === '' && $placa === '') {
                continue; // linha em branco do formulário
            }
            if ($descricao === '' || mb_strlen($descricao) > self::TAMANHO) {
                $erros["veiculos.{$i}.veiculo"] = 'Informe o veículo (até '.self::TAMANHO.' caracteres).';
            }
            if (! self::placaValida($placa) || mb_strlen($placa) > self::TAMANHO) {
                $erros["veiculos.{$i}.placa"] = 'Placa inválida: use ABC1234 ou ABC1D23 (carreta: duas placas separadas por "/").';
            } elseif (isset($placas[self::normalizar($placa)])) {
                $erros["veiculos.{$i}.placa"] = 'Placa repetida para este motorista.';
            }
            $placas[self::normalizar($placa)] = true;
            $lista[] = ['id' => isset($v['id']) ? (int) $v['id'] : null, 'veiculo' => $descricao, 'placa' => self::formatarPlaca($placa)];
        }
        // "Nota fiscal em mãos" (14/12/2026): quem só traz a nota pode ser cadastrado sem veículo (sem_veiculo).
        if ($lista === [] && ! filter_var($dados['sem_veiculo'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $erros['veiculos'] = 'Informe pelo menos um veículo do motorista.';
        }
        if ($erros) {
            throw ValidationException::withMessages($erros);
        }

        return DB::transaction(function () use ($motorista, $rg, $nome, $dados, $lista, $por) {
            $motorista ??= new Motorista(['origem' => 'portal']);
            $motorista->fill(['rg' => $rg, 'rg_normalizado' => self::normalizar($rg), 'nome' => mb_strtoupper($nome),
                'telefone' => trim((string) ($dados['telefone'] ?? '')) ?: null, 'ativo' => (bool) ($dados['ativo'] ?? true)]);
            $motorista->criado_por_id ??= $por?->id;
            $motorista->save();

            $atuais = $motorista->veiculos()->get()->keyBy(fn ($v) => (int) $v->id);
            $mantidos = [];
            foreach ($lista as $v) {
                // Mesmo veículo pelo id (alteração) ou pela placa (reativa o que tinha sido tirado).
                $veiculo = ($v['id'] ? $atuais->get($v['id']) : null)
                    ?? $atuais->first(fn ($a) => $a->placa_normalizada === self::normalizar($v['placa']))
                    ?? new VeiculoMotorista(['motorista_id' => $motorista->id]);
                $veiculo->fill(['veiculo' => mb_strtoupper($v['veiculo']), 'placa' => $v['placa'],
                    'placa_normalizada' => self::normalizar($v['placa']), 'ativo' => true]);
                $veiculo->criado_por_id ??= $por?->id;
                $veiculo->save();
                $mantidos[] = (int) $veiculo->id;
            }
            $motorista->veiculos()->whereNotIn('id', $mantidos)->where('ativo', true)
                ->update(['ativo' => false, 'atualizado_em' => now(), 'atualizado_por_id' => $por?->id]);

            return $motorista->load('veiculosAtivos');
        });
    }

    /** Busca para a tela da nota fiscal: RG, nome ou placa (motoristas ativos, com os veículos ativos). */
    public function buscar(string $termo, int $limite = 20): Collection
    {
        $termo = trim($termo);
        $normalizado = self::normalizar($termo);
        if (mb_strlen($termo) < 2) {
            return collect();
        }

        return Motorista::where('ativo', true)
            ->where(fn ($q) => $q->where('nome', 'like', '%'.mb_strtoupper($termo).'%')
                ->when($normalizado !== '', fn ($q) => $q->orWhere('rg_normalizado', 'like', "%{$normalizado}%")
                    ->orWhereHas('veiculos', fn ($v) => $v->where('ativo', true)->where('placa_normalizada', 'like', "%{$normalizado}%"))))
            ->with('veiculosAtivos')->orderBy('nome')->limit($limite)->get();
    }

    /**
     * Monta o cadastro a partir do histórico das notas fiscais já importadas (PORT007 do portal): um motorista por
     * RG (o nome mais recente) e os veículos (placas) que ele usou. Só acrescenta o que ainda não existe.
     *
     * @return array{motoristas: int, veiculos: int, sem_rg: int}
     */
    public function doHistorico(): array
    {
        $motoristas = [];
        $semRg = 0;
        DB::table('PORT007')->select(['ID', 'RG_MOTO', 'NOME_MOTORISTA', 'VEICULO', 'PLACA_VEICULO'])
            ->orderBy('ID')->chunk(2000, function ($linhas) use (&$motoristas, &$semRg) {
                foreach ($linhas as $l) {
                    $rg = self::normalizar($l->RG_MOTO);
                    if ($rg === '') {
                        $semRg++;

                        continue;
                    }
                    $m = &$motoristas[$rg];
                    $m ??= ['rg' => trim((string) $l->RG_MOTO), 'nome' => '', 'veiculos' => []];
                    $nome = preg_replace('/\s+/', ' ', trim((string) $l->NOME_MOTORISTA));
                    if ($nome !== '') {
                        $m['nome'] = $nome; // o mais recente (ordem do ID)
                    }
                    $placa = self::normalizar($l->PLACA_VEICULO);
                    if ($placa !== '') {
                        $m['veiculos'][$placa] = ['placa' => trim((string) $l->PLACA_VEICULO), 'veiculo' => trim((string) $l->VEICULO)];
                    }
                    unset($m);
                }
            });

        // Gravação em lotes (poucas consultas: roda no fim da importação, dentro do tempo de uma etapa).
        $agora = now();
        $corta = fn (string $s) => mb_substr($s, 0, self::TAMANHO);
        $existentes = Motorista::pluck('id', 'rg_normalizado')->mapWithKeys(fn ($id, $rg) => [(string) $rg => (int) $id])->all();
        $novos = [];
        foreach ($motoristas as $rg => $m) {
            $rg = $corta((string) $rg);
            if (! isset($existentes[$rg]) && ! isset($novos[$rg])) {
                $novos[$rg] = ['rg' => $corta($m['rg']), 'rg_normalizado' => $rg, 'nome' => $corta(mb_strtoupper($m['nome'] ?: 'SEM NOME')),
                    'origem' => 'historico', 'ativo' => true, 'criado_em' => $agora, 'atualizado_em' => $agora];
            }
        }
        foreach (array_chunk(array_values($novos), 250) as $bloco) {
            DB::table('portaria_motoristas')->insert($bloco);
        }
        if ($novos) {
            $existentes = Motorista::pluck('id', 'rg_normalizado')->mapWithKeys(fn ($id, $rg) => [(string) $rg => (int) $id])->all();
        }

        $usadas = VeiculoMotorista::get(['motorista_id', 'placa_normalizada'])
            ->mapWithKeys(fn ($v) => [((int) $v->motorista_id).'|'.$v->placa_normalizada => true])->all();
        $veiculos = [];
        foreach ($motoristas as $rg => $m) {
            $id = $existentes[$corta((string) $rg)] ?? null;
            foreach ($m['veiculos'] as $placa => $v) {
                $placa = $corta((string) $placa);
                if ($id === null || isset($usadas["{$id}|{$placa}"])) {
                    continue;
                }
                $usadas["{$id}|{$placa}"] = true;
                $veiculos[] = ['motorista_id' => $id, 'veiculo' => $corta(mb_strtoupper($v['veiculo'] ?: 'NÃO INFORMADO')),
                    'placa' => $corta($v['placa']), 'placa_normalizada' => $placa, 'ativo' => true, 'criado_em' => $agora, 'atualizado_em' => $agora];
            }
        }
        foreach (array_chunk($veiculos, 250) as $bloco) {
            DB::table('portaria_motorista_veiculos')->insert($bloco);
        }

        return ['motoristas' => count($novos), 'veiculos' => count($veiculos), 'sem_rg' => $semRg];
    }
}
