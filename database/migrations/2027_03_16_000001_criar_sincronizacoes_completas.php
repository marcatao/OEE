<?php

use App\Support\ProceduresBanco;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Velocidade da dbo.sp_sincronizar_ordens_producao sem S_T_A_M_P_/I_N_S_D_T_ na SC2010 (informado pelo usuário em
 * 21/12/2026): a procedure faz a leitura PARCIAL (OPs em aberto, recentes e novas) e, de tempos em tempos, a COMPLETA.
 * Esta tabela NOVA guarda quando foi a última leitura completa de cada sincronização (uma linha por chave).
 * Só CRIA a tabela e reinstala a procedure: nenhum registro existente é alterado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sincronizacoes_completas', function (Blueprint $table) {
            $table->string('chave', 60)->primary();      // item de config/protheus.php (ex.: ordens_producao)
            $table->dateTime('ultima_completa_em');      // UTC
        });

        ProceduresBanco::instalar('sp_sincronizar_ordens_producao');
    }

    public function down(): void
    {
        Schema::dropIfExists('sincronizacoes_completas');
    }
};
