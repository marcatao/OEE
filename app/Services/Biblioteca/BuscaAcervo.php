<?php

namespace App\Services\Biblioteca;

use App\Models\Biblioteca\Emprestimo;
use App\Models\Biblioteca\Livro;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Busca do acervo da Biblioteca — regra ÚNICA (tela pública, gestão e busca ao digitar). Pedido do usuário em
 * 14/12/2026: "uma busca de livros bem inteligente". Funciona igual no SQL Server e no SQLite (o índice é montado em
 * PHP; o acervo tem poucos milhares de livros):
 * - um campo só: cada palavra pode estar no título, autor, categoria, editora, doador, localização, sinopse, ISBN ou
 *   no número do livro; todas as palavras precisam aparecer em algum lugar (palavras curtas como "de", "o" ficam de fora);
 * - sem diferença de acentos e maiúsculas ("ficcao" acha "Ficção");
 * - começo de palavra conta ("admin" acha "Administração") e erro de digitação pequeno também ("lideranca", "liderança",
 *   "lidranca");
 * - relevância: título vale mais que autor, que vale mais que categoria…; a frase inteira no título sobe para o topo;
 * - número do livro ou ISBN digitado vai direto ao livro;
 * - nada encontrado com todas as palavras = mostra os que têm ALGUMA delas ("talvez").
 */
class BuscaAcervo
{
    public const POR_PAGINA = 24;

    public const ORDENS = ['relevancia' => 'Mais relevantes', 'titulo' => 'Título (A–Z)', 'autor' => 'Autor (A–Z)', 'recentes' => 'Chegaram por último'];

    public const FILTROS_SITUACAO = ['todos' => 'Todos', 'disponiveis' => 'Disponíveis', 'emprestados' => 'Emprestados'];

    /** Peso de cada campo na relevância. */
    private const PESOS = ['titulo' => 10, 'autor' => 7, 'categoria' => 4, 'editora' => 3, 'doador' => 2, 'localizacao' => 2, 'sinopse' => 1];

    private const PALAVRAS_VAZIAS = ['a', 'o', 'as', 'os', 'de', 'da', 'do', 'das', 'dos', 'e', 'em', 'no', 'na', 'nos', 'nas', 'um', 'uma',
        'para', 'por', 'com', 'que', 'se', 'ao', 'aos', 'the', 'of', 'and'];

    private const CACHE_VERSAO = 'biblioteca.indice.versao';

    /**
     * @param  array{busca?: ?string, situacao?: ?string, categoria?: ?int, autor?: ?int, ordem?: ?string, pagina?: ?int, gestao?: bool}  $f
     * @return array{livros: LengthAwarePaginator, total: int, talvez: bool, termos: list<string>}
     */
    public function buscar(array $f): array
    {
        $gestao = (bool) ($f['gestao'] ?? false);
        $situacao = $f['situacao'] ?? 'todos';
        $indice = collect($this->indice());

        if (! $gestao || $situacao !== 'indisponiveis') {
            $indice = $indice->where('ativo', true);
        } else {
            $indice = $indice->where('ativo', false);
        }
        if (! empty($f['categoria'])) {
            $indice = $indice->where('categoria_id', (int) $f['categoria']);
        }
        if (! empty($f['autor'])) {
            $indice = $indice->where('autor_id', (int) $f['autor']);
        }
        if (in_array($situacao, ['disponiveis', 'emprestados'], true)) {
            $emprestados = $this->idsEmprestados();
            $indice = $indice->filter(fn ($l) => ($situacao === 'emprestados') === isset($emprestados[$l['id']]));
        }

        $termo = trim((string) ($f['busca'] ?? ''));
        $termos = $this->termos($termo);
        $talvez = false;
        $pontos = [];
        if ($termo !== '') {
            $pontos = $this->pontuar($indice, $termo, $termos, todas: true);
            if ($pontos === [] && count($termos) > 1) {
                $pontos = $this->pontuar($indice, $termo, $termos, todas: false);
                $talvez = $pontos !== [];
            }
            $indice = $indice->filter(fn ($l) => isset($pontos[$l['id']]));
        }

        $ordem = $f['ordem'] ?? ($termo !== '' ? 'relevancia' : 'titulo');
        $indice = match ($ordem) {
            'relevancia' => $termo !== '' ? $indice->sortBy([fn ($a, $b) => $pontos[$b['id']] <=> $pontos[$a['id']], fn ($a, $b) => $a['titulo'] <=> $b['titulo']])
                : $indice->sortBy('titulo'),
            'autor' => $indice->sortBy([['autor', 'asc'], ['titulo', 'asc']]),
            'recentes' => $indice->sortByDesc('id'),
            default => $indice->sortBy('titulo'),
        };

        $total = $indice->count();
        $pagina = max(1, (int) ($f['pagina'] ?? 1));
        $ids = $indice->slice(($pagina - 1) * self::POR_PAGINA, self::POR_PAGINA)->pluck('id')->all();
        $livros = Livro::query()->with(['autor', 'editora', 'categoria', 'localizacao', 'emprestimoAberto.usuario'])
            ->withCount(['reservasAguardando as fila'])
            ->whereIn('id', $ids)->get()->sortBy(fn ($l) => array_search($l->id, $ids, true))->values();

        return [
            'livros' => new LengthAwarePaginator($livros, $total, self::POR_PAGINA, $pagina, ['path' => request()->url(), 'query' => request()->except(['parcial', 'page'])]),
            'total' => $total,
            'talvez' => $talvez,
            'termos' => $termos,
        ];
    }

    /**
     * Sugestões para a caixa de busca (títulos e autores que começam/contêm o que foi digitado).
     *
     * @return list<array{tipo: string, texto: string}>
     */
    public function sugestoes(string $termo, int $limite = 8): array
    {
        $t = $this->normalizar($termo);
        if (mb_strlen($t) < 2) {
            return [];
        }
        $saida = [];
        foreach ($this->indice() as $l) {
            if (! $l['ativo']) {
                continue;
            }
            foreach (['titulo' => 'Livro', 'autor' => 'Autor', 'categoria' => 'Categoria'] as $campo => $tipo) {
                $valor = $l[$campo.'_original'] ?? '';
                if ($valor !== '' && str_contains($l[$campo], $t)) {
                    $chave = $tipo.'|'.$valor;
                    $saida[$chave] ??= ['tipo' => $tipo, 'texto' => $valor, 'inicio' => str_starts_with($l[$campo], $t)];
                }
            }
        }
        uasort($saida, fn ($a, $b) => [$b['inicio'], $a['tipo'], $a['texto']] <=> [$a['inicio'], $b['tipo'], $b['texto']]);

        return array_values(array_map(fn ($s) => ['tipo' => $s['tipo'], 'texto' => $s['texto']], array_slice($saida, 0, $limite)));
    }

    /** Categorias com a quantidade de livros no acervo (filtro em chips). @return Collection<int, array{id: int, nome: string, total: int}> */
    public function categorias(): Collection
    {
        return collect($this->indice())->where('ativo', true)->whereNotNull('categoria_id')
            ->groupBy('categoria_id')
            ->map(fn ($g, $id) => ['id' => (int) $id, 'nome' => $g->first()['categoria_original'], 'total' => $g->count()])
            ->sortByDesc('total')->values();
    }

    /** Números do acervo (cartões do topo). @return array{acervo: int, disponiveis: int, emprestados: int, atrasados: int} */
    public function numeros(): array
    {
        $acervo = collect($this->indice())->where('ativo', true)->count();
        $abertos = Emprestimo::query()->abertos()->get(['id', 'devolucao_prevista', 'devolvido_em']);

        return [
            'acervo' => $acervo,
            'emprestados' => $abertos->count(),
            'disponiveis' => max(0, $acervo - $abertos->count()),
            'atrasados' => $abertos->filter->atrasado()->count(),
        ];
    }

    /** Depois de gravar livro ou cadastro de apoio: o índice é montado de novo. */
    public function esquecer(): void
    {
        Cache::forever(self::CACHE_VERSAO, (int) Cache::get(self::CACHE_VERSAO, 0) + 1);
    }

    public function normalizar(string $texto): string
    {
        $t = Str::lower(Str::ascii($texto));
        $t = (string) preg_replace('/[^a-z0-9]+/', ' ', $t);

        return trim((string) preg_replace('/\s+/', ' ', $t));
    }

    /** @return list<string> palavras da busca, sem as vazias (se só sobrarem vazias, ficam elas). */
    public function termos(string $busca): array
    {
        $todas = array_values(array_filter(explode(' ', $this->normalizar($busca)), fn ($p) => $p !== ''));
        $uteis = array_values(array_filter($todas, fn ($p) => ! in_array($p, self::PALAVRAS_VAZIAS, true)));

        return array_values(array_unique($uteis ?: $todas));
    }

    // ------------------------------------------------------------------------------------------------------------------

    /** @return array<int, float> id => pontos */
    private function pontuar(Collection $indice, string $termo, array $termos, bool $todas): array
    {
        $frase = $this->normalizar($termo);
        $digitos = preg_replace('/\D+/', '', $termo);
        $pontos = [];
        foreach ($indice as $l) {
            // Número do livro ou ISBN digitado: vai direto.
            if ($digitos !== '' && $digitos === trim($termo, " #\t") && ((string) $l['codigo'] === ltrim($digitos, '0') || ($l['isbn'] !== '' && $l['isbn'] === $digitos))) {
                $pontos[$l['id']] = 10000;

                continue;
            }
            $soma = 0.0;
            $achou = 0;
            foreach ($termos as $t) {
                $melhor = $this->pontosDoTermo($l, $t);
                if ($melhor > 0) {
                    $achou++;
                    $soma += $melhor;
                } elseif ($todas) {
                    $soma = 0.0;
                    $achou = 0;
                    break;
                }
            }
            if ($achou === 0) {
                continue;
            }
            if ($frase !== '' && str_contains($l['titulo'], $frase)) {
                $soma += str_starts_with($l['titulo'], $frase) ? 60 : 40;
            }
            if ($frase !== '' && $l['autor'] === $frase) {
                $soma += 30;
            }
            $pontos[$l['id']] = $soma + $achou;
        }

        return $pontos;
    }

    private function pontosDoTermo(array $l, string $t): float
    {
        $melhor = 0.0;
        $tamanho = strlen($t);
        foreach (self::PESOS as $campo => $peso) {
            $texto = $l[$campo];
            if ($texto === '') {
                continue;
            }
            $palavras = $l[$campo.'_palavras'];
            if (in_array($t, $palavras, true)) {
                $p = 3 * $peso;
            } elseif ($tamanho >= 2 && $this->algumaComeca($palavras, $t)) {
                $p = 2 * $peso;
            } elseif ($tamanho >= 3 && str_contains($texto, $t)) {
                $p = 1.2 * $peso;
            } elseif ($tamanho >= 4 && $campo !== 'sinopse' && $this->parecida($palavras, $t)) {
                $p = 1.0 * $peso;
            } else {
                $p = 0;
            }
            $melhor = max($melhor, $p);
        }

        return $melhor;
    }

    private function algumaComeca(array $palavras, string $t): bool
    {
        foreach ($palavras as $p) {
            if (str_starts_with($p, $t)) {
                return true;
            }
        }

        return false;
    }

    /** Erro de digitação: 1 letra (palavras até 6) ou 2 letras (7 ou mais). */
    private function parecida(array $palavras, string $t): bool
    {
        $limite = strlen($t) >= 7 ? 2 : 1;
        foreach ($palavras as $p) {
            if (abs(strlen($p) - strlen($t)) <= $limite && levenshtein($p, $t) <= $limite) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int, true> livros com empréstimo em aberto */
    private function idsEmprestados(): array
    {
        return Emprestimo::query()->abertos()->pluck('livro_id')
            ->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }

    /** @return list<array<string, mixed>> */
    private function indice(): array
    {
        $versao = (int) Cache::get(self::CACHE_VERSAO, 0);

        return Cache::remember('biblioteca.indice.'.$versao, now()->addHours(6), function () {
            $saida = [];
            Livro::query()->with(['autor:id,nome', 'editora:id,nome', 'categoria:id,nome', 'localizacao:id,nome', 'doador:id,nome'])
                ->orderBy('id')
                ->chunk(500, function ($livros) use (&$saida) {
                    foreach ($livros as $l) {
                        $campos = [
                            'titulo' => $l->tituloCompleto(),
                            'autor' => (string) $l->autor?->nome,
                            'categoria' => (string) $l->categoria?->nome,
                            'editora' => (string) $l->editora?->nome,
                            'doador' => (string) $l->doador?->nome,
                            'localizacao' => (string) $l->localizacao?->nome,
                            'sinopse' => Str::limit((string) $l->sinopse, 1500, ''),
                        ];
                        $item = ['id' => (int) $l->id, 'codigo' => (int) $l->codigo, 'ativo' => (bool) $l->ativo,
                            'isbn' => (string) preg_replace('/\D+/', '', (string) $l->isbn),
                            'categoria_id' => $l->categoria_id ? (int) $l->categoria_id : null, 'autor_id' => $l->autor_id ? (int) $l->autor_id : null];
                        foreach ($campos as $campo => $valor) {
                            $normal = $this->normalizar($valor);
                            $item[$campo] = $normal;
                            $item[$campo.'_palavras'] = $normal === '' ? [] : array_values(array_unique(explode(' ', $normal)));
                            $item[$campo.'_original'] = $valor;
                        }
                        $saida[] = $item;
                    }
                });

            return $saida;
        });
    }
}
