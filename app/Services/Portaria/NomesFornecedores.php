<?php

namespace App\Services\Portaria;

use App\Models\Portaria\FornecedorPortaria;

/**
 * Nome do fornecedor EXIBIDO nas notas fiscais da Portaria (pedido do usuário em 16/12/2026: "exibir o nome mais recente,
 * para não ter questionamento"): o nome atual do cadastro (`portaria_fornecedores`, pelo CNPJ da nota) vale nas telas,
 * na busca e no CSV; sem cadastro, o que está gravado na nota. NADA é alterado no banco: `PORT007.FORNECEDOR` continua
 * com o nome da época e aparece como "na nota" quando é diferente. Regra única (Fluxo do dia e relatório de notas).
 * Scoped: o cadastro é lido uma vez por requisição.
 */
class NomesFornecedores
{
    /** @var array<string, string>|null CNPJ (só dígitos) => nome atual */
    private ?array $mapa = null;

    /** @return array{nome: string, na_nota: ?string} nome a exibir e o gravado na nota (só quando é diferente) */
    public function daNota(mixed $cnpj, mixed $fornecedorGravado): array
    {
        $gravado = trim((string) $fornecedorGravado);
        $atual = $this->mapa()[preg_replace('/\D/', '', (string) $cnpj)] ?? null;
        if ($atual === null || $atual === '' || mb_strtoupper($atual) === mb_strtoupper($gravado)) {
            return ['nome' => $gravado, 'na_nota' => null];
        }

        return ['nome' => $atual, 'na_nota' => $gravado !== '' ? $gravado : null];
    }

    /**
     * CNPJs (só dígitos e com pontuação, sempre TEXTO — número faz o SQL Server converter a coluna) dos fornecedores cujo
     * nome atual contém o termo: a busca das notas acha também pelo nome corrigido.
     *
     * @return array<int, string>
     */
    public function cnpjsDoNome(string $termo, int $limite = 400): array
    {
        $termo = trim($termo);
        if ($termo === '') {
            return [];
        }
        $cnpjs = [];
        foreach (FornecedorPortaria::where('nome', 'like', '%'.mb_strtoupper($termo).'%')->limit($limite)->pluck('cnpj') as $c) {
            $c = (string) $c;
            $cnpjs[] = $c;
            if (strlen($c) === 14) {
                $cnpjs[] = substr($c, 0, 2).'.'.substr($c, 2, 3).'.'.substr($c, 5, 3).'/'.substr($c, 8, 4).'-'.substr($c, 12, 2);
            }
        }

        return $cnpjs;
    }

    /** @return array<string, string> */
    private function mapa(): array
    {
        if ($this->mapa === null) {
            $this->mapa = [];
            foreach (FornecedorPortaria::query()->get(['cnpj', 'nome']) as $f) {
                $this->mapa[(string) $f->cnpj] = (string) $f->nome;
            }
        }

        return $this->mapa;
    }
}
