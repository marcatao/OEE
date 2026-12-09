<?php

namespace App\Services\Manutencao;

use App\Models\Manutencao\AtivoManutencao;
use App\Models\Manutencao\LocalManutencao;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Prévia (09/12/2026) dos Ativos que, na verdade, são LUGARES (salas, banheiros, recepção…): até aqui ficavam em
 * `os_ativos`; agora têm o cadastro de Locais. SÓ LÊ: monta a proposta de como cada um ficaria como Local (código, nome,
 * tipo, centro de custo, unidade) para o usuário conferir. A conversão só será feita depois da decisão dele, num comando
 * separado (o ativo antigo é desativado, nunca excluído, e as OS antigas continuam com o `ativo_manutencao_id`).
 */
class AtivosQueSaoLocais
{
    /** Palavra (sem acento, maiúscula) → tipo do Local. A ordem importa: a mais específica primeiro. */
    public const PALAVRAS = [
        'SALA DE REUNIAO' => 'Sala de reunião',
        'SALA DE SERVIDOR' => 'Sala de servidores',
        'SALA DOS SERVIDORES' => 'Sala de servidores',
        'DATACENTER' => 'Sala de servidores',
        'CPD' => 'Sala de servidores',
        'BANHEIRO' => 'Banheiro',
        'SANITARIO' => 'Banheiro',
        'LAVABO' => 'Banheiro',
        'VESTIARIO' => 'Vestiário',
        'REFEITORIO' => 'Refeitório',
        'COPA' => 'Refeitório',
        'COZINHA' => 'Refeitório',
        'RECEPCAO' => 'Recepção',
        'PORTARIA' => 'Recepção',
        'ESCRITORIO' => 'Escritório',
        'ALMOXARIFADO' => 'Almoxarifado',
        'ESTACIONAMENTO' => 'Área externa',
        'PATIO' => 'Área externa',
        'JARDIM' => 'Área externa',
        'AREA EXTERNA' => 'Área externa',
        'AUDITORIO' => 'Sala',
        'SALA' => 'Sala',
    ];

    /**
     * Ativos (ativos e inativos, todas as unidades) cuja descrição, tipo ou código parece um lugar, com a proposta.
     *
     * @return Collection<int, array{ativo: AtivoManutencao, codigo: string, nome: string, tipo: string, centro_custo: ?string, unidade: string, local_existe: bool, observacao: ?string}>
     */
    public function propostas(): Collection
    {
        $existentes = LocalManutencao::withoutGlobalScopes()->pluck('codigo')->map(fn ($c) => mb_strtoupper(trim((string) $c)))->flip();

        return AtivoManutencao::withoutGlobalScopes()->orderBy('codigo')->get()
            ->map(function (AtivoManutencao $a) use ($existentes) {
                $tipo = $this->tipoDe($a->descricao.' '.$a->tipo);
                if ($tipo === null) {
                    return null;
                }
                $codigo = mb_strtoupper(trim((string) $a->codigo));

                return [
                    'ativo' => $a,
                    'codigo' => $codigo,
                    'nome' => $this->nomeDe((string) $a->descricao),
                    'tipo' => $tipo,
                    'centro_custo' => trim((string) $a->centro_custo) ?: null,
                    'unidade' => $a->unidade,
                    'local_existe' => isset($existentes[$codigo]),
                    'observacao' => trim((string) $a->local) !== '' ? 'Local antigo do ativo: '.trim((string) $a->local) : null,
                ];
            })->filter()->values();
    }

    /** Tipo do Local pela primeira palavra-chave encontrada (null = não parece um lugar). */
    public function tipoDe(string $texto): ?string
    {
        $t = ' '.preg_replace('/[^A-Z0-9]+/', ' ', mb_strtoupper(Str::ascii($texto))).' ';
        foreach (self::PALAVRAS as $palavra => $tipo) {
            if (str_contains($t, ' '.$palavra.' ') || str_contains($t, ' '.$palavra.'S ')) {
                return $tipo;
            }
        }

        return null;
    }

    /** "UTENSILIOS-BANHEIROS RH" → "BANHEIROS RH": tira o prefixo de utensílios que vinha da planilha de ativos. */
    public function nomeDe(string $descricao): string
    {
        $nome = trim(preg_replace('/^\s*UTENS[IÍ]LIOS\s*[-–—:]\s*/iu', '', $descricao));

        return mb_substr($nome !== '' ? $nome : trim($descricao), 0, 120);
    }
}
