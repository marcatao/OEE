<?php

namespace App\Console\Commands;

use App\Models\Biblioteca\Livro;
use App\Services\Biblioteca\GestaoBiblioteca;
use Illuminate\Console\Command;

/** Busca na web a capa dos livros que ainda não têm (Google Books e Open Library). */
class BibliotecaBuscarCapas extends Command
{
    protected $signature = 'biblioteca:buscar-capas {--limite=100} {--de-novo : tenta também os que já foram buscados sem sucesso}';

    protected $description = 'Busca na web a capa dos livros da biblioteca que não têm capa';

    public function handle(GestaoBiblioteca $gestao): int
    {
        $livros = Livro::query()->with('autor')->whereNull('capa')
            ->when(! $this->option('de-novo'), fn ($q) => $q->whereNull('capa_buscada_em'))
            ->orderBy('id')->limit(max(1, (int) $this->option('limite')))->get();
        $achou = 0;
        foreach ($livros as $l) {
            $ok = $gestao->buscarCapaAutomatica($l);
            $achou += (int) $ok;
            $this->line(($ok ? '✓ ' : '· ').$l->codigo.' '.$l->titulo);
        }
        $this->info("Capas encontradas: {$achou} de {$livros->count()}.");

        return self::SUCCESS;
    }
}
