<?php

namespace App\Console\Commands;

use App\Services\Biblioteca\ImportadorBiblioteca;
use Illuminate\Console\Command;

/**
 * Importa a biblioteca da Intranet antiga (INF_BIBLI_*) e as capas, as mesmas etapas do botão em
 * Segurança › Importar Biblioteca. Pode rodar de novo: só traz o que falta.
 */
class BibliotecaImportar extends Command
{
    protected $signature = 'biblioteca:importar {--sem-web : não busca na web as capas que faltarem} {--conferir : só mostra as quantidades}';

    protected $description = 'Importa livros, cadastros, empréstimos e capas da biblioteca da Intranet antiga';

    public function handle(ImportadorBiblioteca $importador): int
    {
        [$ok, $mensagem] = $importador->testarOrigem();
        $this->line($mensagem);
        if (! $ok) {
            return self::FAILURE;
        }
        $this->table(['Tabela', 'Intranet', 'Portal'], collect($importador->conferencia())->map(fn ($v, $k) => [$k, $v['origem'], $v['portal']])->values()->all());
        if ($this->option('conferir')) {
            return self::SUCCESS;
        }

        $importador->limpar();
        $estado = $importador->iniciar(! $this->option('sem-web'));
        while ($estado['etapa'] !== 'fim') {
            $estado = $importador->continuar(20);
            $this->line(now()->format('H:i:s').' · '.(ImportadorBiblioteca::ETAPAS[$estado['etapa']] ?? $estado['etapa']).' · '.json_encode($estado['contagem']));
        }
        $this->info('Importação concluída.');
        if ($estado['codigos_sem_de_para']) {
            $this->warn('Pessoas da Intranet sem De-Para (CD_FUNC => empréstimos): '.json_encode($estado['codigos_sem_de_para']));
        }
        foreach ($estado['erros'] as $erro) {
            $this->warn($erro);
        }

        return self::SUCCESS;
    }
}
