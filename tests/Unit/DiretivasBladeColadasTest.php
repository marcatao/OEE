<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Diretiva do Blade colada numa palavra ("OS@if (...)") não é compilada, mas o "@endif" seguinte pode ser: o bloco
 * fecha no lugar errado e a tela inteira sai desalinhada (tela da OS, 21/12/2026). Use {{ $x ? '...' : '' }} no texto.
 */
class DiretivasBladeColadasTest extends TestCase
{
    public function test_nenhuma_tela_tem_diretiva_colada_numa_palavra(): void
    {
        $raiz = dirname(__DIR__, 2).'/resources/views';
        $erros = [];
        $arquivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz));
        foreach ($arquivos as $arquivo) {
            if (! str_ends_with($arquivo->getFilename(), '.blade.php')) {
                continue;
            }
            foreach (file($arquivo->getPathname()) as $n => $linha) {
                if (preg_match('/[A-Za-z0-9]@(if|elseif|else|endif|foreach|endforeach|unless|endunless|isset|endisset|php|endphp)\b/', $linha)) {
                    $erros[] = substr($arquivo->getPathname(), strlen($raiz) + 1).':'.($n + 1);
                }
            }
        }

        $this->assertSame([], $erros, 'Diretiva do Blade colada numa palavra: '.implode(', ', $erros));
    }
}
