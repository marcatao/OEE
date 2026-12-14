<?php

namespace App\Models\Biblioteca;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

/** Configuração da Biblioteca (uma linha): aviso semanal dos atrasados ligado/desligado e o último envio. */
class Configuracao extends Model
{
    use Auditavel;

    protected $table = 'biblioteca_configuracao';

    protected $fillable = ['aviso_atrasos_ativo', 'aviso_atrasos_enviado_em', 'aviso_atrasos_resultado'];

    protected $attributes = ['aviso_atrasos_ativo' => true];

    protected function casts(): array
    {
        return ['aviso_atrasos_ativo' => 'boolean', 'aviso_atrasos_enviado_em' => 'datetime'];
    }

    public static function atual(): self
    {
        return self::query()->orderBy('id')->first() ?? self::create(['aviso_atrasos_ativo' => true]);
    }
}
