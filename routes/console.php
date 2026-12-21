<?php

use App\Models\ApontamentoEstado;
use App\Models\Compras\PedidoCompra;
use App\Models\Maquina;
use App\Models\OrdemProducao;
use App\Models\Usuario;
use App\Services\Aplicativo\VersoesAplicativo;
use App\Services\Assistente\ClienteClaude;
use App\Services\Assistente\DiagnosticoErro;
use App\Services\Compras\PedidoCompraMuro;
use App\Services\Entra\SincronizacaoEntra;
use App\Services\Estrutura\OrganizacaoEdificacoes;
use App\Services\FotoPerfil;
use App\Services\HorarioApontamento;
use App\Services\ImportadorGruposEntra;
use App\Services\ImportadorUsuariosEntra;
use App\Services\InfoBanco;
use App\Services\LimpezaEstrutura;
use App\Services\Manutencao\AtivosQueSaoLocais;
use App\Services\Manutencao\EscalonamentoManutencao;
use App\Services\Manutencao\GeradorPreventivas;
use App\Services\Manutencao\LimpezaChamadosUnidade;
use App\Services\Manutencao\SsAutomatica;
use App\Services\MaquinasSemIot;
use App\Services\MetaPorHora;
use App\Services\MetaProducao;
use App\Services\PecasProduzidas;
use App\Services\Protheus\AgendaSincronizacoes;
use App\Services\Protheus\SincronizadorProtheus;
use App\Services\RecursosHumanos\Aniversariantes;
use App\Services\Seguranca\ControleApis;
use App\Services\Seguranca\MonitorApis;
use App\Services\Seguranca\PainelAcessos;
use App\Services\Seguranca\SeparacaoGestaoRh;
use App\Services\Site\AvisosSite;
use App\Services\Site\TrabalheConosco;
use App\Services\SituacaoMaquina;
use App\Services\Teams\GatilhosTeams;
use App\Services\TurnoDaMaquina;
use App\Support\ProceduresBanco;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

Artisan::command('banco:testar', function (InfoBanco $banco) {
    foreach ($banco->descricao() as $rotulo => $valor) {
        $this->line(sprintf('%14s: %s', $rotulo, $valor));
    }
    [$ok, $mensagem] = $banco->testar();
    $ok ? $this->info("Conexão OK: {$mensagem}") : $this->error("Falha na conexão: {$mensagem}");

    return $ok ? 0 : 1;
})->purpose('Mostra a conexão com o banco configurada no .env e testa se ela funciona');

// Recria as procedures do portal a partir de database/procedures/*.sql (cada arquivo começa com ALTER PROCEDURE).
// Use depois de atualizar o código, se um desses arquivos mudou. Só no SQL Server; não mexe em registros.
Artisan::command('banco:procedures', function () {
    if (DB::getDriverName() !== 'sqlsrv') {
        $this->warn('As procedures só existem no SQL Server; este banco é '.DB::getDriverName().'.');

        return 0;
    }
    foreach (ProceduresBanco::todas() as $nome) {
        ProceduresBanco::instalar($nome);
        $this->info("dbo.{$nome}: atualizada.");
    }

    return 0;
})->purpose('Recria as procedures do banco do portal (database/procedures)');

Artisan::command('usuarios:listar', function () {
    $this->table(
        ['ID', 'Nome', 'E-mail', 'Perfil', 'Grupos', 'Situação', 'Último login (UTC)'],
        Usuario::with('grupos')->orderBy('nome')->get()->map(fn ($u) => [
            $u->id, $u->nome, $u->email, $u->rotuloPerfil(), $u->grupos->pluck('nome')->join(', '),
            $u->ativo ? 'ativo' : 'inativo', $u->ultimo_login_em,
        ]),
    );
})->purpose('Lista os usuários do portal');

Artisan::command('usuarios:perfil {email} {perfil}', function (string $email, string $perfil) {
    // admin = todos os perfis (recupera o acesso total); sem_acesso = nenhum; ou um perfil novo, que é acrescentado.
    $novos = array_keys(Usuario::perfisDisponiveis());
    if (! in_array($perfil, ['admin', 'sem_acesso', ...$novos], true)) {
        $this->error('Perfil inválido. Use: admin (todos), sem_acesso ou '.implode(', ', $novos));

        return 1;
    }
    $usuario = Usuario::where('email', $email)->first();
    if (! $usuario) {
        $this->error("Usuário {$email} não encontrado (ele precisa entrar no portal uma vez).");

        return 1;
    }
    $usuario->definirPerfis(match ($perfil) {
        'admin' => $novos,
        'sem_acesso' => [],
        default => array_unique([...$usuario->perfisAcesso(), $perfil]),
    });
    $this->info("{$email}: ".$usuario->rotuloPerfil().'.');
})->purpose('Define os perfis de um usuário (admin = todos, sem_acesso = nenhum, ou acrescenta um perfil) — útil para recuperar o acesso');

Artisan::command('usuarios:ativar {email} {--desativar : Bloqueia a entrada do usuário no portal}', function (string $email) {
    $usuario = Usuario::where('email', $email)->first();
    if (! $usuario) {
        $this->error("Usuário {$email} não encontrado.");

        return 1;
    }
    $usuario->update(['ativo' => ! $this->option('desativar')]);
    $this->info($email.($this->option('desativar') ? ' desativado.' : ' ativado.'));
})->purpose('Ativa ou desativa um usuário do portal');

// Sincronização com o Protheus (só leitura). Mesmo serviço do botão em Administração > Banco de dados.
$sincronizarProtheus = function ($comando, ?string $tabela, string $disparo, bool $completa = false): int {
    $sincronizador = app(SincronizadorProtheus::class);
    $chaves = $tabela ? [$tabela] : array_keys($sincronizador->itens());
    $falhou = false;

    foreach ($chaves as $chave) {
        if (! array_key_exists($chave, $sincronizador->itens())) {
            $comando->error("Tabela desconhecida: {$chave}. Use: ".implode(', ', array_keys($sincronizador->itens())));

            return 1;
        }
        $comando->info("Sincronizando {$chave} a partir de {$sincronizador->origem($chave)}...");
        $r = $sincronizador->sincronizar($chave, $disparo, completa: $completa);
        if ($r->situacao === 'sucesso') {
            $comando->info("  OK: {$r->lidos} lidos, {$r->novos} novos, {$r->atualizados} atualizados, {$r->excluidos} excluídos no Protheus, {$r->ignorados} sem alteração.");
        } else {
            $comando->error("  Falhou: {$r->mensagem}");
            $falhou = true;
        }
    }

    return $falhou ? 1 : 0;
};

Artisan::command('protheus:sincronizar {tabela? : Só esta tabela (ex.: centros_custo); vazio = todas} {--agendado : Marca a execução como automática no histórico} {--completa : Relê as tabelas de movimento (SD3, SD2) inteiras, não só as novidades}', function (?string $tabela = null) use ($sincronizarProtheus) {
    return $sincronizarProtheus($this, $tabela, $this->option('agendado') ? 'agendado' : 'comando', (bool) $this->option('completa'));
})->purpose('Sincroniza as tabelas do Protheus (config/protheus.php) com o portal');

Artisan::command('protheus:centros-custo', function () use ($sincronizarProtheus) {
    return $sincronizarProtheus($this, 'centros_custo', 'comando');
})->purpose('Atalho de "protheus:sincronizar centros_custo"');

// Periodicidade por tabela (Segurança › Banco de dados, coluna "Periodicidade"): a cada minuto o agendador confere quais
// tabelas estão na hora e sincroniza uma de cada vez. Precisa do agendador do Laravel rodando no servidor (README,
// "Sincronização automática com o Protheus").
Artisan::command('protheus:sincronizar-agendadas', function (AgendaSincronizacoes $agendas) use ($sincronizarProtheus) {
    $devidas = $agendas->devidas();
    if (! $devidas) {
        $this->line('Nenhuma tabela na hora de sincronizar.');

        return 0;
    }
    $falhou = false;
    foreach ($devidas as $chave) {
        $falhou = $sincronizarProtheus($this, $chave, 'agendado') !== 0 || $falhou;
    }

    return $falhou ? 1 : 0;
})->purpose('Sincroniza as tabelas do Protheus que estão na hora, pela periodicidade da tela Banco de dados');
// Em segundo plano (o schedule:run volta na hora e os outros agendamentos seguem); trava de no máximo 3 h: se o
// processo morrer, a próxima rodada não fica presa por um dia inteiro.
Schedule::command('protheus:sincronizar-agendadas')->everyMinute()->withoutOverlapping(180)->runInBackground();

// Sinal de vida do agendador: a tela Banco de dados mostra se o serviço está rodando no servidor.
Schedule::call(fn () => Cache::forever('agendador.sinal', now()->toIso8601String()))->everyMinute()->name('sinal-do-agendador');

// Sincronização automática: liga com PROTHEUS_SINCRONIZAR_CRON no .env e o agendador do Laravel rodando
// ("php artisan schedule:work" como serviço, ou "php artisan schedule:run" a cada minuto no Agendador de Tarefas).
if ($agenda = config('protheus.agenda')) {
    Schedule::command('protheus:sincronizar --agendado')->cron($agenda)->withoutOverlapping();
    if ($completa = config('protheus.agenda_completa')) {
        Schedule::command('protheus:sincronizar --agendado --completa')->cron($completa)->withoutOverlapping();
    }
}

// Ordens de serviço: gera as OS preventivas dos planos (PAMP) que estão chegando. Roda todo dia com o agendador.
Artisan::command('os:gerar-preventivas', function (GeradorPreventivas $gerador) {
    $criadas = $gerador->gerar();
    foreach ($criadas as $os) {
        $this->line("  {$os->numeroFormatado()} — {$os->descricao} (prevista para {$os->prevista_para->format('d/m/Y')})");
    }
    $this->info(count($criadas).' OS preventiva(s) gerada(s).');
})->purpose('Gera as OS preventivas programadas nos planos de preventiva (PAMP)');
Schedule::command('os:gerar-preventivas')->dailyAt('05:10')->withoutOverlapping();

// Peças pelo IoT: refaz as que ficaram desatualizadas (aviso do Integrador MQTT perdido). Idempotente.
Artisan::command('pecas:conferir', function (PecasProduzidas $pecas) {
    $r = $pecas->conferir();
    $this->info("Peças conferidas: {$r['apontamentos']} apontamento(s) refeito(s), {$r['ops']} OP(s) somada(s).");
})->purpose('Refaz as peças dos apontamentos do IoT que ficaram desatualizadas e soma a quantidade real das OPs');
Schedule::command('pecas:conferir')->everyFiveMinutes()->withoutOverlapping()->runInBackground();

// Metas de produção: registra (metas_producao) a meta do item MO da estrutura das OPs atuais das máquinas quando muda,
// para que mudar a estrutura não altere a meta para trás.
Artisan::command('metas:registrar', function (MetaProducao $metas) {
    $n = 0;
    OrdemProducao::whereIn('id', Maquina::withoutGlobalScopes()->where('ativo', true)
        ->whereNotNull('ordem_producao_id')->select('ordem_producao_id'))
        ->get()->each(function ($op) use ($metas, &$n) {
            $metas->registrar($op);
            $n++;
        });
    // Meta e peças de cada hora do turno de hoje, por OP (metas_producao_horas), mesmo sem ninguém abrir as telas.
    $turno = app(TurnoDaMaquina::class);
    $pecas = app(PecasProduzidas::class);
    $porHora = app(MetaPorHora::class);
    $fuso = HorarioApontamento::fuso();
    $maquinas = 0;
    Maquina::withoutGlobalScopes()->where('ativo', true)->comIotAtivo()->with('ordemProducao')->get()
        ->each(function ($m) use ($turno, $pecas, $porHora, $fuso, &$maquinas) {
            [$de, $ate] = $turno->periodo($m);
            if (now()->lessThan($de)) {
                return;
            }
            $aps = ApontamentoEstado::where('maquina_id', $m->id)->tocando($de, $ate)
                ->get(['id', 'maquina_id', 'ordem_producao_id', 'inicio', 'fim', 'pecas', 'atualizado_em']);
            $porHora->completar($m, $pecas->porHora($m, $de, $ate, $fuso, $aps), $de, $ate, $fuso, $aps, $m->ordemProducao);
            $maquinas++;
        });
    $this->info("Metas conferidas de {$n} OP(s); metas por hora gravadas de {$maquinas} máquina(s).");
})->purpose('Registra as metas de produção (item MO da estrutura) das OPs atuais e a meta/peças de cada hora do turno');
Schedule::command('metas:registrar')->everyFiveMinutes()->withoutOverlapping()->runInBackground();

// SS automática: paradas EM ABERTO com legenda que abre SS e sem chamado (aviso do integrador perdido). Idempotente.
Artisan::command('ss:conferir-automaticas', function (SsAutomatica $ss) {
    foreach ($ss->conferirAbertos() as $id => $texto) {
        $this->line("Apontamento {$id}: {$texto}");
    }
})->purpose('Abre a SS automática das paradas em aberto com legenda "Abre SS" que ficaram sem chamado');
Schedule::command('ss:conferir-automaticas')->everyFiveMinutes()->withoutOverlapping()->runInBackground();

// Escalonamento da Manutenção (18/12/2026): SS sem atendimento / OS sem conclusão além da meta da área avisam o Gestor
// de Manutenção e, passado o "Escalar diretor" depois desse aviso, o Diretor Industrial (App\Services\Manutencao\EscalonamentoManutencao).
Artisan::command('os:escalonar', function (EscalonamentoManutencao $escalonamento) {
    $r = $escalonamento->conferir();
    $this->info("Escalonamento: {$r['avisados']} aviso(s) novo(s), {$r['resolvidos']} encerrado(s).");
})->purpose('Avisa o Gestor de Manutenção e o Diretor Industrial das SS sem atendimento e das OS sem conclusão além da meta');
Schedule::command('os:escalonar')->everyMinute()->withoutOverlapping(10)->runInBackground();

// Só o apontamento mais recente de cada máquina fica em aberto (ajuste manual × IoT): encerra os anteriores.
Artisan::command('apontamentos:conferir-abertos', function () {
    $this->info(HorarioApontamento::conferirAbertos().' apontamento(s) em aberto encerrado(s).');
})->purpose('Encerra apontamentos em aberto que não são o mais recente da máquina (só o último fica em aberto)');
Schedule::command('apontamentos:conferir-abertos')->everyFiveMinutes()->withoutOverlapping()->runInBackground();

// Cadastra as contas novas do Entra ID já BLOQUEADAS (inativas, sem perfil); quem já existe só muda de situação com
// "Espelhar a situação" ligado em Segurança › Sincronização Entra ID.
Artisan::command('usuarios:importar-entra', function (ImportadorUsuariosEntra $importador) {
    $r = $importador->importar();
    $this->info("Entra ID: {$r['lidos']} contas lidas, {$r['criados']} cadastradas bloqueadas, {$r['existentes']} já existiam, {$r['ignorados']} ignoradas.");
})->purpose('Cadastra todas as contas do Entra ID que ainda não estão no portal, bloqueadas até a liberação');
// O horário saiu daqui (18/12/2026): a sincronização roda pela agenda de Segurança › Sincronização Entra ID.

// Foto de perfil Entra ID → portal (pedido do usuário em 16/12/2026): troca no portal a foto que mudou no Entra ID.
// O sentido portal → Entra ID acontece na hora, ao trocar a foto no Meu perfil ou no app (FotoPerfil::trocar).
Artisan::command('usuarios:sincronizar-fotos {--usuario= : id de um usuário só}', function (FotoPerfil $fotos) {
    try {
        $r = $fotos->sincronizarDoEntra($this->option('usuario') ? (int) $this->option('usuario') : null);
    } catch (RuntimeException $e) { // Entra ID não configurado ou token recusado
        $this->warn($e->getMessage());

        return;
    }
    $this->info("Fotos: {$r['lidos']} usuários lidos, {$r['trocadas']} trocadas pelo Entra ID, {$r['marcadas']} só marcadas (1ª vez), {$r['sem_foto']} sem foto no Entra ID, {$r['erros']} erros.");
})->purpose('Traz para o portal as fotos de perfil que mudaram no Microsoft Entra ID');
Schedule::command('usuarios:sincronizar-fotos')->everyThirtyMinutes()->withoutOverlapping()->runInBackground();

// Grupos de SEGURANÇA do Entra ID e os membros ("Entra manda": inclusão e exclusão só no Entra); depois dos usuários.
Artisan::command('grupos:importar-entra', function (ImportadorGruposEntra $importador) {
    $r = $importador->importar();
    $this->info("Entra ID: {$r['grupos']} grupos de segurança, {$r['novos']} novos, {$r['desativados']} desativados, {$r['incluidos']} membros incluídos, {$r['removidos']} removidos, {$r['ativados']} usuários desbloqueados.");
})->purpose('Copia os grupos de segurança do Entra ID e os membros de cada um (as páginas e os perfis são do portal)');

// Sincronização com o Entra ID pela AGENDA da tela Segurança › Sincronização Entra ID (18/12/2026): a cada minuto
// confere se chegou um horário configurado (ou o "Sincronizar agora") e roda contas + grupos como a tela manda.
Artisan::command('entra:sincronizar-agendada', function (SincronizacaoEntra $sincronizacao) {
    $execucao = $sincronizacao->executarSeDevido();
    if ($execucao) {
        $execucao->situacao === 'sucesso' ? $this->info($execucao->mensagem) : $this->error((string) $execucao->mensagem);
    }
})->purpose('Roda a sincronização com o Entra ID nos dias e horários configurados em Segurança › Sincronização Entra ID');
Schedule::command('entra:sincronizar-agendada')->everyMinute()->withoutOverlapping(180)->runInBackground();

// Retenção do registro de páginas abertas (Segurança › Acesso às páginas): apaga SÓ as linhas de `acessos_paginas` mais
// antigas que oee.acessos_paginas.dias_retencao (0 = guarda para sempre), em lotes. Nenhuma outra tabela é tocada.
Artisan::command('acessos:limpar-paginas', function () {
    $apagadas = app(PainelAcessos::class)->limparPaginasAntigas();
    $this->info($apagadas === null ? 'Retenção desligada (dias_retencao = 0): nada apagado.' : "Acessos às páginas apagados (fora da retenção): {$apagadas}.");
})->purpose('Apaga os registros de páginas abertas mais antigos que a retenção configurada');
Schedule::command('acessos:limpar-paginas')->dailyAt('03:23')->withoutOverlapping()->runInBackground();

// Retenção do Controle de APIs: apaga SÓ os erros (apis.dias_erros) e os contadores por hora (apis.dias_uso) antigos.
Artisan::command('apis:limpar', function () {
    $r = app(ControleApis::class)->limpar();
    $this->info('Controle de APIs: '.($r['erros'] ?? 'retenção desligada').' erro(s) e '.($r['uso'] ?? 'retenção desligada').' contador(es) por hora apagados.');
    // Monitoramento de APIs: só as verificações e os acessos recebidos antigos (incidentes e trilha ficam).
    $m = app(MonitorApis::class)->limpar();
    $this->info('Monitoramento de APIs: '.($m['verificacoes'] ?? 'retenção desligada').' verificação(ões) e '.($m['requisicoes'] ?? 'retenção desligada').' acesso(s) recebido(s) apagados.');
})->purpose('Apaga os erros, contadores, verificações e acessos das APIs mais antigos que a retenção configurada');
Schedule::command('apis:limpar')->dailyAt('03:37')->withoutOverlapping()->runInBackground();

// Monitoramento de APIs (21/12/2026): verifica os endpoints vencidos (cada um no seu intervalo), os certificados TLS e
// manda os e-mails dos alertas. Os avisos pelo Teams saem pelo teams:gatilhos (gatilho api_incidente).
Artisan::command('apis:verificar {--api= : Código de uma API} {--todos : Ignora o intervalo de cada endpoint}', function () {
    $r = app(MonitorApis::class)->verificarVencidos($this->option('api') ?: null, (bool) $this->option('todos'));
    $this->info("Monitoramento de APIs: {$r['verificados']} verificação(ões), {$r['falhas']} com falha, {$r['emails']} e-mail(s) de alerta.");
})->purpose('Verifica as APIs monitoradas (Segurança › Monitoramento de APIs)');
Schedule::command('apis:verificar')->everyMinute()->withoutOverlapping(10)->runInBackground();

// Preenche a situação (produzindo | parada) e a OP atual das máquinas pelo apontamento real mais recente de cada uma.
// Opcional e só quando pedido: mexe em registros existentes (sem --confirmar só mostra).
Artisan::command('maquinas:situacao-pelos-apontamentos {--confirmar : Grava de verdade}', function () {
    $situacao = app(SituacaoMaquina::class);
    $ids = ApontamentoEstado::query()->distinct()->pluck('maquina_id');
    $this->line("Máquinas com apontamento: {$ids->count()}.");
    if (! $this->option('confirmar')) {
        $this->warn('Nada foi alterado. Para gravar: php artisan maquinas:situacao-pelos-apontamentos --confirmar');

        return 0;
    }
    foreach ($ids as $id) {
        $situacao->recalcular((int) $id);
    }
    $this->info('Situação e OP atual atualizadas pelo apontamento mais recente de cada máquina.');
})->purpose('Preenche situação e OP atual das máquinas pelo último apontamento real (opcional)');

// Inativa as máquinas ativas que não têm nenhum canal IoT (dispositivo ativo + canal). Pedido do usuário; mexe em
// registros existentes, por isso fica num comando (sem --confirmar só lista).
Artisan::command('maquinas:desativar-sem-iot {--confirmar : Inativa de verdade}', function () {
    $servico = app(MaquinasSemIot::class);
    $maquinas = $servico->encontrar();
    $this->line("Máquinas ativas sem canal IoT ativo: {$maquinas->count()}.");
    foreach ($maquinas as $m) {
        $this->line("  {$m->codigo} — {$m->nome}");
    }
    if (! $this->option('confirmar')) {
        $this->warn('Nada foi alterado. Para inativar: php artisan maquinas:desativar-sem-iot --confirmar');

        return 0;
    }
    $servico->inativar();
    $this->info("{$maquinas->count()} máquina(s) inativada(s).");
})->purpose('Inativa as máquinas sem canal IoT (dispositivo ativo + canal)');

// OS preventivas geradas sem solicitante (antes de 30/11/2026): preenche com o usuário do responsável do plano para que
// possam ser avaliadas. Pedido do usuário; mexe em registros existentes, por isso fica num comando (sem --confirmar só lista).
Artisan::command('os:preencher-solicitante-preventivas {--confirmar : Grava de verdade}', function (GeradorPreventivas $gerador) {
    $lista = $gerador->preventivasSemSolicitante();
    $this->line('OS preventivas sem solicitante que serão preenchidas: '.count($lista).'.');
    $usuarios = Usuario::whereIn('id', array_unique(array_column($lista, 'usuario_id')))->pluck('nome', 'id');
    foreach ($lista as ['os' => $os, 'usuario_id' => $usuarioId]) {
        $this->line("  OS {$os->id} ({$os->status}) — {$os->titulo} → ".($usuarios[$usuarioId] ?? "usuário {$usuarioId}"));
    }
    if (! $this->option('confirmar')) {
        $this->warn('Nada foi alterado. Para gravar: php artisan os:preencher-solicitante-preventivas --confirmar');

        return 0;
    }
    $this->info($gerador->preencherSolicitantes().' OS preventiva(s) com o solicitante preenchido.');
})->purpose('Preenche o solicitante das OS preventivas antigas com o responsável do plano');

// Apaga TODAS as plantas, edificações e linhas (pedido do usuário em 14/12/2026: dados de teste). Sem --confirmar só
// LISTA o que seria apagado e as máquinas/locais que ficam soltos (sem linha / sem edificação). Faça backup antes.
Artisan::command('estrutura:limpar {--confirmar : Apaga de verdade}', function () {
    $limpeza = new LimpezaEstrutura;
    $sim = fn ($v) => $v ? 'ativa' : 'inativa';
    $p = $limpeza->plano();
    $this->info('Plantas que serão APAGADAS: '.count($p['plantas']));
    $this->table(['Código', 'Nome', 'Unidade', 'Situação'], array_map(fn ($r) => [$r->codigo, $r->nome, $r->unidade, $sim($r->ativo)], $p['plantas']));
    $this->info('Edificações que serão APAGADAS: '.count($p['edificacoes']));
    $this->table(['Código', 'Nome', 'Planta', 'Situação'], array_map(fn ($r) => [$r->codigo, $r->nome, $r->planta, $sim($r->ativo)], $p['edificacoes']));
    $this->info('Linhas que serão APAGADAS: '.count($p['linhas']));
    $this->table(['Código', 'Nome', 'Planta', 'Edificação', 'Situação'], array_map(fn ($r) => [$r->codigo, $r->nome, $r->planta, $r->edificacao ?? '—', $sim($r->ativo)], $p['linhas']));
    $this->info('Máquinas vinculadas (NÃO são apagadas; ficam SEM linha): '.count($p['maquinas']));
    $this->table(['Código', 'Nome', 'Unidade', 'Situação', 'Linha atual'], array_map(fn ($r) => [$r->codigo, $r->nome, $r->unidade, $sim($r->ativo), $r->linha], $p['maquinas']));
    $this->info('Locais vinculados (NÃO são apagados; ficam SEM edificação): '.count($p['locais']));
    $this->table(['Código', 'Nome', 'Edificação atual'], array_map(fn ($r) => [$r->codigo, $r->nome, $r->edificacao], $p['locais']));
    if (! $this->option('confirmar')) {
        $this->warn('Nada foi apagado. Para apagar: php artisan estrutura:limpar --confirmar (faça backup do banco antes).');

        return 0;
    }
    if (! $this->confirm('Apagar DEFINITIVAMENTE todas as plantas, edificações e linhas listadas? Não dá para desfazer.', false)) {
        $this->line('Cancelado. Nada foi apagado.');

        return 1;
    }
    $r = $limpeza->executar();
    $this->info("Pronto: {$r['plantas']} planta(s), {$r['edificacoes']} edificação(ões) e {$r['linhas']} linha(s) apagadas; "
        ."{$r['maquinas_sem_linha']} máquina(s) sem linha e {$r['locais_sem_edificacao']} local(is) sem edificação.");
})->purpose('Apaga todas as plantas, edificações e linhas (dados de teste); sem --confirmar só lista');

// Apaga as tabelas antigas dos pedidos de venda (SC9, WMS D12, volumes DCU, partes, tempos, movimento, produtividade e
// regras) que ficaram SEM USO quando o status passou a vir do C5_XSTEX do SC5 (pedido do usuário em 16/12/2026: "remova as
// tabelas SC9 D12 e as demais"). Migração nunca apaga dados: por isso fica aqui, à mão. Sem --confirmar só LISTA.
Artisan::command('faturamento:remover-tabelas-wms {--confirmar : Apaga de verdade}', function () {
    $tabelas = ['pedidos_venda_partes', 'pedidos_venda_etapas_vistas', 'pedidos_venda_tempos', 'pedidos_venda_movimento_dia',
        'pedidos_venda_produtividade', 'pedidos_venda_notas', 'pedidos_venda_volumes', 'pedidos_venda_wms',
        'pedidos_venda_liberacoes', 'regras_etapa_pedido'];
    $existentes = array_values(array_filter($tabelas, fn ($t) => Schema::hasTable($t)));
    $this->table(['Tabela', 'Linhas'], array_map(fn ($t) => [$t, DB::table($t)->count()], $existentes));
    if (! $existentes) {
        $this->info('Nenhuma tabela antiga no banco. Nada a fazer.');

        return 0;
    }
    if (! $this->option('confirmar')) {
        $this->warn('Nada foi apagado. Para apagar: php artisan faturamento:remover-tabelas-wms --confirmar (faça backup do banco antes).');

        return 0;
    }
    if (! $this->confirm('Apagar DEFINITIVAMENTE as tabelas listadas? Não dá para desfazer.', false)) {
        $this->line('Cancelado. Nada foi apagado.');

        return 1;
    }
    foreach ($existentes as $t) {
        Schema::dropIfExists($t);
        $this->line("Apagada: {$t}");
    }
    $this->info('Pronto. Rode "php artisan banco:documentar" se quiser a documentação sem elas.');
})->purpose('Apaga as tabelas antigas do WMS dos pedidos de venda (sem uso desde o status pelo C5_XSTEX); sem --confirmar só lista');

// Limpa TODOS os chamados (SS e OS, com interações, avaliações, horas, anexos...) de UMA unidade — só a Tecnologia.
// Pedido do usuário em 11/12/2026 (começar a Tecnologia em produção com o ambiente limpo; Manutenção e Ferramentaria
// ficam). APAGA registros: sem --confirmar só mostra o que seria apagado. Faça backup do banco antes.
Artisan::command('os:limpar-unidade {unidade=tecnologia : Só "tecnologia"} {--confirmar : Apaga de verdade}', function () {
    try {
        $limpeza = new LimpezaChamadosUnidade((string) $this->argument('unidade'));
    } catch (InvalidArgumentException $e) {
        $this->error($e->getMessage());

        return 1;
    }
    $mostrar = function (array $linhas, string $verbo) {
        $this->table(['O quê', 'Tabela', 'Ação', 'Linhas'], array_map(fn ($l) => [$l['rotulo'], $l['tabela'],
            $l['acao'] === 'apagar' ? $verbo : 'desvincular', $l['quantidade']], $linhas));
    };
    $unidade = $this->argument('unidade');
    if (! $this->option('confirmar')) {
        $mostrar($limpeza->plano(), 'apagar');
        $this->line('Arquivos de anexos (fotos, vídeos, documentos) que serão apagados: '.$limpeza->quantidadeArquivos().'.');
        if ($mantidas = $limpeza->ssMantidas()) {
            $this->line("SS da unidade que FICAM (a OS delas é de outra unidade): {$mantidas}.");
        }
        $this->warn("Nada foi apagado. Para apagar: php artisan os:limpar-unidade {$unidade} --confirmar (faça backup do banco antes).");

        return 0;
    }
    if (! $this->confirm("Apagar DEFINITIVAMENTE todas as SS e OS da unidade {$unidade}? Não dá para desfazer.", false)) {
        $this->line('Cancelado. Nada foi apagado.');

        return 1;
    }
    $r = $limpeza->executar();
    $mostrar($r['linhas'], 'apagado');
    $this->info("Pronto. Arquivos de anexos apagados: {$r['arquivos']}.");
})->purpose('Apaga todas as SS e OS da Tecnologia (com interações, avaliações, horas e anexos); sem --confirmar só lista');

// Pedidos de compra (tabela muro do Protheus): lê o número, a aprovação, a conclusão e os valores devolvidos pelo
// Protheus para os pedidos ainda não finalizados. Também é lido ao abrir a solicitação de material e a OS.
Artisan::command('compras:atualizar-pedidos', function (PedidoCompraMuro $muro) {
    $total = 0;
    PedidoCompra::query()->whereNotIn('status', PedidoCompra::FINAIS)->with('itens')->chunkById(500, function ($lote) use ($muro, &$total) {
        $total += $muro->atualizar($lote);
    });
    $this->info("{$total} pedido(s) de compra com novidades do Protheus.");
})->purpose('Lê na tabela muro a situação dos pedidos de compra gerados no Protheus');
if ($agendaCompras = config('compras.agenda')) {
    Schedule::command('compras:atualizar-pedidos')->cron($agendaCompras)->withoutOverlapping();
}

// Pergunte para Alumbra: confere a configuração e faz uma chamada mínima à Claude, mostrando o erro exato e como resolver.
Artisan::command('assistente:testar', function (ClienteClaude $cliente) {
    $chave = (string) config('assistente.chave');
    $this->line(sprintf('%14s: %s', 'Chave', $chave === '' ? '(vazia)' : substr($chave, 0, 10).'…'.substr($chave, -4)));
    foreach (['modelo', 'esforco', 'fallback', 'timeout', 'max_tokens'] as $c) {
        $this->line(sprintf('%14s: %s', ucfirst($c), var_export(config("assistente.{$c}"), true)));
    }
    try {
        $r = $cliente->enviar(['system' => [['type' => 'text', 'text' => 'Responda apenas: OK']],
            'messages' => [['role' => 'user', 'content' => 'Teste de conexão do portal.']], 'tools' => []]);
        $texto = trim(implode('', array_map(fn ($b) => ($b['type'] ?? '') === 'text' ? $b['text'] : '', $r['content'])));
        $this->info("Claude respondeu ({$r['model']}): {$texto}");

        return 0;
    } catch (Throwable $e) {
        $d = DiagnosticoErro::de($e);
        $this->error($d->mensagem);
        $this->line('Detalhe: '.$d->detalhe);
        if ($d->dica) {
            $this->warn('Como resolver: '.$d->dica);
        }

        return 1;
    }
})->purpose('Testa a configuração do assistente "Pergunte para Alumbra" com uma chamada mínima à Claude');

// Plantas atuais → edificações da planta MATRIZ (decisão do usuário em 09/12/2026). Mexe em registros existentes, por
// isso fica num comando separado (sem --confirmar só mostra a prévia; com --confirmar grava tudo numa transação).
Artisan::command('estrutura:organizar-edificacoes {--confirmar : Grava de verdade}', function (OrganizacaoEdificacoes $organizacao) {
    $plano = $organizacao->plano();
    $this->line($plano['matriz_existe'] ? 'Planta MATRIZ: já existe.' : 'Planta MATRIZ: será criada (unidade "Todas").');
    if (! $plano['itens']) {
        $this->info('Nada a reorganizar: as plantas já estão organizadas em edificações da MATRIZ.');

        return 0;
    }
    foreach ($plano['itens'] as $item) {
        $p = $item['planta'];
        $this->line("  Planta {$p->codigo} \"{$p->nome}\" → edificação \"{$item['edificacao']}\" da MATRIZ"
            .($item['edificacao_existe'] ? ' (já existe)' : '').($p->ativo ? '; a planta fica desativada' : ''));
        foreach ($item['linhas'] as $l) {
            $this->line("    Linha {$l->codigo} — {$l->nome} ({$l->maquinas_count} máquina(s), continuam nela)");
        }
    }
    foreach ($plano['conflitos'] as $c) {
        $this->error($c);
    }
    if ($plano['conflitos']) {
        return 1;
    }
    if (! $this->option('confirmar')) {
        $this->warn('Nada foi alterado. Para gravar: php artisan estrutura:organizar-edificacoes --confirmar');

        return 0;
    }
    $t = $organizacao->aplicar();
    $this->info("Feito: {$t['edificacoes']} edificação(ões) criada(s), {$t['linhas']} linha(s) na MATRIZ, {$t['plantas']} planta(s) desativada(s).");
})->purpose('Transforma as plantas atuais em edificações da planta MATRIZ (linhas e máquinas mantidas)');

// Ativos que são LUGARES (salas, banheiros…) → proposta de Locais (09/12/2026). SÓ PRÉVIA: não grava nada. A conversão
// será feita num comando separado, só depois de o usuário conferir esta lista e decidir.
Artisan::command('locais:propor-dos-ativos {--csv= : Também grava a lista neste arquivo CSV (;)}', function (AtivosQueSaoLocais $previa) {
    $propostas = $previa->propostas();
    if ($propostas->isEmpty()) {
        $this->info('Nenhum ativo parece ser um lugar (sala, banheiro, recepção…).');

        return 0;
    }
    $linhas = $propostas->map(fn ($p) => [
        $p['ativo']->id, $p['ativo']->codigo, mb_strimwidth((string) $p['ativo']->descricao, 0, 45, '…'), $p['ativo']->ativo ? 'ativo' : 'inativo',
        $p['codigo'].($p['local_existe'] ? ' (JÁ EXISTE)' : ''), mb_strimwidth($p['nome'], 0, 40, '…'), $p['tipo'], $p['centro_custo'] ?? '—',
        config('oee.unidades')[$p['unidade']] ?? $p['unidade'], $p['observacao'] ?? '',
    ]);
    $this->table(['ID ativo', 'Código ativo', 'Descrição do ativo', 'Situação', '→ Código local', 'Nome', 'Tipo', 'CC', 'Unidade', 'Observação'], $linhas->all());
    if ($arquivo = $this->option('csv')) {
        $f = fopen($arquivo, 'w');
        fwrite($f, "\xEF\xBB\xBF");
        fputcsv($f, ['id_ativo', 'codigo_ativo', 'descricao_ativo', 'situacao_ativo', 'codigo_local', 'nome_local', 'tipo_local', 'centro_custo', 'unidade', 'observacao'], ';');
        $propostas->each(fn ($p) => fputcsv($f, [$p['ativo']->id, $p['ativo']->codigo, $p['ativo']->descricao, $p['ativo']->ativo ? 'ativo' : 'inativo',
            $p['codigo'], $p['nome'], $p['tipo'], $p['centro_custo'], $p['unidade'], $p['observacao']], ';'));
        fclose($f);
        $this->info("Lista gravada em {$arquivo}.");
    }
    $this->warn($propostas->count().' ativo(s) parecem lugares. NADA foi alterado: confira a lista (o que entra, códigos, nomes e tipos) e avise para a conversão.');

    return 0;
})->purpose('Prévia (só leitura): ativos que parecem lugares e como ficariam no cadastro de Locais');

// Gatilhos de mensagens pelo Teams (Segurança › Parâmetros do Teams, 09/12/2026): detecta o que mudou nas tabelas
// sincronizadas (ex.: Falta de produtos) e envia os avisos pela conta remetente. Fora da sincronização, para não pesar
// nela: a mensagem sai em até 1 minuto. Sem gatilho ligado não faz nada.
Artisan::command('teams:gatilhos', function (GatilhosTeams $gatilhos) {
    $r = $gatilhos->verificar();
    $this->info("Gatilhos do Teams: {$r['detectados']} novos avisos, {$r['enviados']} enviados, {$r['erros']} com erro.");
})->purpose('Detecta os acontecimentos dos gatilhos do Teams e envia as mensagens');
Schedule::command('teams:gatilhos')->everyMinute()->withoutOverlapping(15)->runInBackground();

// Webmaster (14/12/2026): aviso por e-mail do que chega pelo site (contatos para os destinatários do assunto, currículos
// para os da vaga ou do banco de talentos), pelo SMTP de Segurança › SMTP. Fora da requisição do site: quem envia não
// espera o servidor de e-mail. Sem SMTP configurado, espera sem gastar tentativas.
Artisan::command('site:enviar-avisos', function (AvisosSite $avisos) {
    $r = $avisos->enviarPendentes();
    $this->info("Avisos do site: {$r['enviados']} enviados, {$r['erros']} com erro, {$r['sem_destino']} sem destinatário"
        .($r['aguardando_smtp'] ? ' (aguardando o SMTP)' : '').'.');
})->purpose('Envia por e-mail os contatos e currículos recebidos pelo site');
Schedule::command('site:enviar-avisos')->everyMinute()->withoutOverlapping(15)->runInBackground();

// LGPD do Trabalhe conosco (decisão do usuário em 14/12/2026, como promete o aviso do site): currículos recebidos há mais
// de 90 dias são APAGADOS de vez (arquivo, histórico e linha). Só aqui, nunca em migração.
Artisan::command('site:limpar-curriculos', function (TrabalheConosco $trabalhe) {
    $this->info('Currículos apagados pela LGPD (mais de '.TrabalheConosco::DIAS_LGPD.' dias): '.$trabalhe->apagarVencidos().'.');
})->purpose('Apaga os currículos do site recebidos há mais de 90 dias (LGPD)');
Schedule::command('site:limpar-curriculos')->dailyAt('03:41')->withoutOverlapping()->runInBackground();

// Publicação AUTOMÁTICA do aplicativo (pedido do usuário em 10/12/2026): o APK gerado (Gradle assembleRelease copia para
// app-movel/apk/oee-alumbra.apk) chega ao servidor com o código; se o build for maior que todos os publicados em
// Segurança › Aplicativo, entra como versão ATIVA e OBRIGATÓRIA, com o texto da versão do app-movel/VERSOES.md.
// Mesmo arquivo da última conferência = nada (só compara tamanho e data).
Artisan::command('aplicativo:publicar-repositorio {--forcar : relê o arquivo mesmo sem mudança}', function (VersoesAplicativo $versoes) {
    try {
        $v = $versoes->publicarDoRepositorio((bool) $this->option('forcar'));
    } catch (ValidationException $e) {
        $this->error(collect($e->errors())->flatten()->implode(' '));

        return 1;
    }
    $this->info($v ? "Versão {$v->nome} (build {$v->codigo}) publicada como atualização obrigatória." : 'Nenhuma versão nova do aplicativo no repositório.');

    return 0;
})->purpose('Publica o APK do repositório (app-movel/apk) como atualização obrigatória do aplicativo');
Schedule::command('aplicativo:publicar-repositorio')->everyMinute()->withoutOverlapping(10)->runInBackground();

// Biblioteca: busca na web as capas que faltam, aos poucos (100 por hora; cada livro é tentado uma vez). Os avisos de
// pedido de livro e de livros atrasados (semanal) saem pelos gatilhos do Teams (GatilhosTeams, `teams:gatilhos`).
Schedule::command('biblioteca:buscar-capas --limite=100')->hourly()->withoutOverlapping(120)->runInBackground();

// Recursos humanos › Aniversariantes (16/12/2026): a postagem "Feliz aniversário!" do dia no Integra (uma por dia, a
// partir das 07:00 locais). Roda a cada hora até a noite: se a lista do mês chegar mais tarde, a postagem sai na hora seguinte.
Artisan::command('aniversariantes:postar', function (Aniversariantes $aniversariantes) {
    $registro = $aniversariantes->garantirPostagemDeHoje(forcar: true);
    $this->info($registro ? "Postagem dos aniversariantes de {$registro->dia} publicada no Integra ({$registro->total} pessoa(s))."
        : 'Nada a publicar agora (sem aniversariante hoje, já publicada ou antes das '.Aniversariantes::POSTAR_A_PARTIR_DE.').');

    return 0;
})->purpose('Publica no Integra os aniversariantes do dia (uma postagem por dia)');
// Sem runInBackground: roda rápido e o erro fica no log do agendador. Também tenta ao abrir o Integra e a página.
Schedule::command('aniversariantes:postar')->everyFifteenMinutes()->between('07:00', '22:00')->withoutOverlapping(10);

// Gestão de RH separada por tela (pedido do usuário em 17/12/2026): quem tinha o perfil antigo `gestao_rh` (usuário ou
// grupo) perdeu os controles; este comando dá os quatro perfis novos (Integra, Cardápio, Biblioteca, Aniversariantes) a
// essas pessoas e grupos. Só ACRESCENTA (o `gestao_rh` fica, sem efeito). Migração nunca muda registros: à mão.
Artisan::command('perfis:separar-gestao-rh {--confirmar : Grava de verdade}', function () {
    $separacao = new SeparacaoGestaoRh;
    $plano = $separacao->plano();
    $this->info('Usuários com o perfil antigo Gestão de RH: '.count($plano['usuarios']));
    $this->table(['Id', 'Nome', 'E-mail', 'Situação'], array_map(fn ($u) => [$u->id, $u->nome, $u->email, $u->ativo ? 'ativo' : 'inativo'], $plano['usuarios']));
    $this->info('Grupos com o perfil antigo: '.count($plano['grupos']));
    $this->table(['Id', 'Grupo'], array_map(fn ($g) => [$g->id, $g->nome], $plano['grupos']));
    $this->line('Cada um recebe: Gestão do Integra, Controle do Cardápio, Controle da Biblioteca e Controle dos Aniversariantes.');
    if (! $this->option('confirmar')) {
        $this->warn('Nada foi gravado. Para gravar: php artisan perfis:separar-gestao-rh --confirmar');

        return 0;
    }
    $r = $separacao->executar();
    $this->info("Pronto: {$r['linhas']} perfil(is) novo(s) para {$r['usuarios']} usuário(s) e {$r['grupos']} grupo(s).");

    return 0;
})->purpose('Dá os perfis novos da Gestão de RH a quem tinha o perfil antigo gestao_rh; sem --confirmar só lista');
