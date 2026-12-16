<?php

namespace App\Services\Biblioteca;

use App\Models\Biblioteca\Livro;

/**
 * Postagens "Livro novo na biblioteca" no Integra (16/12/2026): o mural reconhece a postagem pelo
 * `biblioteca_livros.id_post` e mostra o cartão `biblioteca._postagem-integra` no lugar da galeria (o texto fica só
 * para a busca e o leitor de tela), como o dos aniversariantes. Scoped: o mapa é lido uma vez por requisição.
 */
class PostagensLivro
{
    /** @var array<int, int>|null ID_POST => id do livro */
    private ?array $mapa = null;

    /** @var array<int, Livro|null> */
    private array $livros = [];

    public function livroDaPostagem(int $idPost): ?Livro
    {
        $this->mapa ??= Livro::query()->whereNotNull('id_post')->pluck('id', 'id_post')
            ->mapWithKeys(fn ($id, $post) => [(int) $post => (int) $id])->all();
        $id = $this->mapa[$idPost] ?? null;
        if (! $id) {
            return null;
        }

        return $this->livros[$id] ??= Livro::query()->with(['autor', 'editora', 'categoria', 'emprestimoAberto'])->find($id);
    }

    /**
     * Texto escrito TODO EM MAIÚSCULAS (como no acervo da Intranet) em "Título Bonito", com as palavras pequenas em
     * minúsculas (de, da, e, para…) menos a primeira. Texto que já tem minúsculas fica como veio.
     */
    public function bonito(?string $texto): ?string
    {
        $texto = trim((string) $texto);
        if ($texto === '' || mb_strtoupper($texto) !== $texto) {
            return $texto === '' ? null : $texto;
        }
        $pequenas = ['a', 'o', 'as', 'os', 'e', 'de', 'da', 'do', 'das', 'dos', 'em', 'no', 'na', 'nos', 'nas', 'um', 'uma',
            'para', 'por', 'com', 'ao', 'aos', 'à', 'às', 'ou', 'sem', 'sob', 'sobre', 'pelo', 'pela', 'the', 'of', 'and'];
        $palavras = preg_split('/(\s+)/u', mb_strtolower($texto), -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $primeira = true;
        foreach ($palavras as $i => $p) {
            if (trim($p) === '') {
                continue;
            }
            $depoisDePontuacao = $i >= 2 && preg_match('/[:.!?—–-]$/u', $palavras[$i - 2]);
            if ($primeira || $depoisDePontuacao || ! in_array($p, $pequenas, true)) {
                $palavras[$i] = mb_strtoupper(mb_substr($p, 0, 1)).mb_substr($p, 1);
            }
            $primeira = false;
        }

        return implode('', $palavras);
    }
}
