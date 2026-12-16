<?php

namespace App\Services\Portaria;

use App\Models\Portaria\EmpresaVisitante;
use App\Models\Portaria\FornecedorPortaria;
use App\Models\Portaria\Motorista;
use App\Models\Portaria\MovimentoGestor;
use App\Models\Portaria\NotaFiscalPortaria;
use App\Models\Portaria\SaidaFrota;
use App\Models\Portaria\VeiculoFrota;
use App\Models\Portaria\VeiculoGestor;
use App\Models\Portaria\Visita;
use App\Models\Portaria\Visitante;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Regra ÚNICA das operações da Portaria (telas Visitas, Frotas, Gestores e Notas fiscais), pedido do usuário em
 * 30/11/2026. O operador só registra ENTRADA e SAÍDA (não edita cadastro nem movimento); a saída grava o horário do
 * clique; o que não teve saída continua visível. Nada se duplica (visitante pelo RG, empresa pelo nome, quem já está
 * na empresa/fora não entra/sai de novo). As tabelas PORT seguem o sistema antigo; cada operação também vai para
 * `portaria_eventos` (quem, quando, de onde).
 */
class OperacaoPortaria
{
    public const TAMANHO = 50;

    /** Código do fornecedor das notas em `portaria_eventos.tabela` (coluna de 10 caracteres, feita para PORT001…PORT007). */
    public const EVENTO_FORNECEDOR = 'FORNEC_NF';

    public const MOTIVOS = ['Coleta de mercadoria', 'Prestação de serviço', 'Reunião', 'Devolução', 'Entrega', 'Outros'];

    // ---------------------------------------------------------------- pessoas (usuários do portal)

    /** Funcionários da Alumbra para escolher (responsável pela visita, gestor, motorista da frota). */
    public static function pessoas(): Builder
    {
        return Usuario::query()->where('entra_oid', 'not like', 'sistema:%')->whereNotNull('nome')->orderBy('nome');
    }

    private function pessoa(mixed $id, string $campo, string $rotulo): Usuario
    {
        $usuario = $id ? self::pessoas()->whereKey((int) $id)->first() : null;
        if (! $usuario) {
            throw ValidationException::withMessages([$campo => "Escolha o {$rotulo}."]);
        }

        return $usuario;
    }

    // ---------------------------------------------------------------- visitas

    public static function normalizarRg(?string $rg): string
    {
        return preg_replace('/[^A-Z0-9]/', '', mb_strtoupper(trim((string) $rg)));
    }

    /** Busca de visitantes por RG, nome ou empresa (ignora os cadastros sem nome do histórico). */
    public function buscarVisitantes(string $termo, int $limite = 30)
    {
        $termo = trim($termo);
        if (mb_strlen($termo) < 2) {
            return collect();
        }
        $rg = self::normalizarRg($termo);
        $coluna = DB::getQueryGrammar()->wrap('RG');

        return Visitante::query()->select(['ID', 'RG', 'NOME', 'ID_EMPRESA', 'TELEFONE', 'EMAIL'])->with('empresa')->whereNotNull('NOME')->where('NOME', '<>', '')
            ->where(fn ($q) => $q->where('NOME', 'like', '%'.$termo.'%')
                ->when($rg !== '', fn ($q) => $q->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE({$coluna}, '.', ''), '-', ''), ' ', ''), '/', '') like ?", ['%'.$rg.'%']))
                ->orWhereHas('empresa', fn ($e) => $e->where('NOME', 'like', '%'.$termo.'%')))
            ->orderByDesc('ID')->limit($limite)->get();
    }

    /** Visitante com o mesmo RG (sem pontuação), se houver. */
    public function visitantePorRg(string $rg, ?int $ignorar = null): ?Visitante
    {
        $coluna = DB::getQueryGrammar()->wrap('RG');

        return Visitante::query()->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE({$coluna}, '.', ''), '-', ''), ' ', ''), '/', '') = ?", [self::normalizarRg($rg)])
            ->when($ignorar, fn ($q) => $q->where('ID', '<>', $ignorar))->orderByDesc('ID')->first();
    }

    public function cadastrarEmpresa(string $nome, Usuario $por): EmpresaVisitante
    {
        $nome = mb_strtoupper(preg_replace('/\s+/', ' ', trim($nome)));
        if ($nome === '' || mb_strlen($nome) > self::TAMANHO) {
            throw ValidationException::withMessages(['empresa_nome' => 'Informe o nome da empresa (até '.self::TAMANHO.' caracteres).']);
        }
        $coluna = DB::getQueryGrammar()->wrap('NOME');
        if ($existe = EmpresaVisitante::whereRaw("UPPER(RTRIM({$coluna})) = ?", [$nome])->first()) {
            throw ValidationException::withMessages(['empresa_nome' => "A empresa {$existe->NOME} já está cadastrada: escolha na lista."]);
        }
        $empresa = DB::transaction(function () use ($nome, $por) {
            $dados = ['NOME' => $nome, 'RESP' => $por->id, 'DT_ULT_ALT' => now()];
            if (DB::getDriverName() !== 'sqlsrv') {
                $dados['ID'] = (int) EmpresaVisitante::max('ID') + 1; // nos testes (SQLite) o ID não é automático
            }
            DB::table('PORT002')->insert($dados);

            return EmpresaVisitante::where('NOME', $nome)->first();
        });
        $this->evento('PORT002', (int) $empresa->ID, 'cadastro', $por, $nome);

        return $empresa;
    }

    /** Cadastro do visitante: nome, documento e empresa obrigatórios; RG não repete; foto opcional (JPEG em base64). */
    public function cadastrarVisitante(array $dados, Usuario $por): Visitante
    {
        $nome = mb_strtoupper(preg_replace('/\s+/', ' ', trim((string) ($dados['nome'] ?? ''))));
        $rg = trim((string) ($dados['rg'] ?? ''));
        $erros = [];
        if ($nome === '' || mb_strlen($nome) > self::TAMANHO) {
            $erros['nome'] = 'Informe o nome do visitante (até '.self::TAMANHO.' caracteres).';
        }
        if (self::normalizarRg($rg) === '' || mb_strlen($rg) > self::TAMANHO) {
            $erros['rg'] = 'Informe o RG ou outro documento do visitante.';
        } elseif ($existe = $this->visitantePorRg($rg)) {
            $erros['rg'] = "Já existe visitante com este documento: {$existe->NOME}. Busque e escolha o cadastro dele.";
        }
        $empresa = isset($dados['empresa_id']) ? EmpresaVisitante::find((int) $dados['empresa_id']) : null;
        if (! $empresa) {
            $erros['empresa_id'] = 'Escolha a empresa do visitante (ou cadastre a empresa antes).';
        }
        foreach (['telefone' => 'telefone', 'email' => 'e-mail'] as $campo => $rotulo) {
            if (mb_strlen((string) ($dados[$campo] ?? '')) > self::TAMANHO) {
                $erros[$campo] = "O {$rotulo} tem no máximo ".self::TAMANHO.' caracteres.';
            }
        }
        $foto = $this->foto($dados['foto'] ?? null, $erros);
        if ($erros) {
            throw ValidationException::withMessages($erros);
        }
        $visitante = Visitante::create(['RG' => $rg, 'NOME' => $nome, 'ID_EMPRESA' => (int) $empresa->ID, 'FOTO' => $foto,
            'TELEFONE' => trim((string) ($dados['telefone'] ?? '')) ?: null, 'EMAIL' => trim((string) ($dados['email'] ?? '')) ?: null,
            'RESP' => $por->id, 'DT_ULT_ATUIALIZAO' => now()]);
        $this->evento('PORT001', (int) $visitante->ID, 'cadastro', $por, $nome);

        return $visitante;
    }

    /** Foto tirada pela câmera do navegador: JPEG em base64 (sem o "data:image/jpeg;base64,", como no sistema antigo). */
    private function foto(?string $foto, array &$erros): ?string
    {
        $foto = trim((string) $foto);
        if ($foto === '') {
            return null;
        }
        $foto = preg_replace('#^data:image/jpeg;base64,#', '', $foto);
        $binario = base64_decode($foto, true);
        if ($binario === false || ! str_starts_with($binario, "\xFF\xD8") || strlen($binario) > 400 * 1024) {
            $erros['foto'] = 'A foto não pôde ser lida. Tire a foto de novo.';

            return null;
        }

        return $foto;
    }

    /** Visita em andamento (na empresa) do visitante, se houver. */
    public function visitaAberta(int $visitanteId): ?Visita
    {
        return Visita::where('ID_VISITANTE', $visitanteId)->where('STATUS', 0)->orderByDesc('ID')->first();
    }

    public function entradaVisita(Visitante $visitante, array $dados, Usuario $por): Visita
    {
        $responsavel = $this->pessoa($dados['responsavel_id'] ?? null, 'responsavel_id', 'responsável pela visita');
        $motivo = (string) ($dados['motivo'] ?? '');
        if (! in_array($motivo, self::MOTIVOS, true)) {
            throw ValidationException::withMessages(['motivo' => 'Escolha o motivo da visita.']);
        }
        if (! $visitante->NOME || ! EmpresaVisitante::find((int) $visitante->ID_EMPRESA)) {
            throw ValidationException::withMessages(['visitante' => 'O cadastro deste visitante está incompleto (sem nome ou sem empresa): cadastre o visitante de novo.']);
        }

        return DB::transaction(function () use ($visitante, $responsavel, $motivo, $por) {
            Visitante::whereKey($visitante->ID)->lockForUpdate()->first();
            if ($aberta = $this->visitaAberta((int) $visitante->ID)) {
                throw ValidationException::withMessages(['visitante' => "{$visitante->NOME} já está na empresa desde ".$this->hora($aberta->DT_IN).': registre a saída antes.']);
            }
            $visita = Visita::create(['ID_VISITANTE' => (int) $visitante->ID, 'ID_EMPRESA' => (int) $visitante->ID_EMPRESA,
                'ID_RESPONSAVEL' => $responsavel->id, 'DT_IN' => now(), 'DT_OUT' => null, 'STATUS' => 0, 'RESPONSAVEL' => $por->id,
                'DT_ULT_ALTERACAO' => now(), 'MOTIVO' => $motivo]);
            $this->evento('PORT003', (int) $visita->ID, 'entrada', $por, "{$visitante->NOME} → {$responsavel->nome}");

            return $visita;
        });
    }

    public function saidaVisita(Visita $visita, Usuario $por): Visita
    {
        return DB::transaction(function () use ($visita, $por) {
            $visita = Visita::whereKey($visita->ID)->lockForUpdate()->firstOrFail();
            if ((int) $visita->STATUS !== 0) {
                throw ValidationException::withMessages(['visita' => 'Esta visita já teve a saída registrada.']);
            }
            $visita->update(['DT_OUT' => now(), 'STATUS' => 1, 'RESPONSAVEL' => $por->id, 'DT_ULT_ALTERACAO' => now()]);
            $this->evento('PORT003', (int) $visita->ID, 'saida', $por);
            // Motorista das notas fiscais: a saída da visita também dá a saída das notas ligadas a ela.
            $ids = DB::table('portaria_nota_visitas')->where('visita_id', (int) $visita->ID)->pluck('nota_id')->map(fn ($id) => (int) $id)->all();
            if ($ids !== []) {
                $this->fecharNotas(NotaFiscalPortaria::whereIntegerInRaw('ID', $ids)->where('STATUS', 0)->lockForUpdate()->get(), $por);
            }

            return $visita;
        });
    }

    // ---------------------------------------------------------------- frota

    public function cadastrarVeiculo(array $dados, Usuario $por): VeiculoFrota
    {
        $nome = mb_strtoupper(preg_replace('/\s+/', ' ', trim((string) ($dados['nome'] ?? ''))));
        $placa = CadastroMotoristas::formatarPlaca(trim((string) ($dados['placa'] ?? '')));
        $erros = [];
        if ($nome === '' || mb_strlen($nome) > self::TAMANHO) {
            $erros['nome'] = 'Informe o veículo (até '.self::TAMANHO.' caracteres).';
        }
        if (! CadastroMotoristas::placaValida($placa)) {
            $erros['placa'] = 'Placa inválida: use ABC1234 ou ABC1D23.';
        } elseif (VeiculoFrota::get(['PLACA'])->contains(fn ($v) => CadastroMotoristas::normalizar($v->PLACA) === CadastroMotoristas::normalizar($placa))) {
            $erros['placa'] = 'Já existe veículo da frota com esta placa.';
        }
        $foto = $this->foto($dados['foto'] ?? null, $erros);
        if ($erros) {
            throw ValidationException::withMessages($erros);
        }
        $veiculo = VeiculoFrota::create(['NOME' => $nome, 'PLACA' => $placa, 'STATUS' => 0, 'RESPONSAVEL' => $por->id, 'DT_ULT_ALT' => now(), 'FOTO' => $foto]);
        $this->evento('PORT004', (int) $veiculo->ID, 'cadastro', $por, "{$nome} {$placa}");

        return $veiculo;
    }

    /** Saída aberta (em serviço) do veículo ou do motorista. */
    public function saidaAbertaVeiculo(int $veiculoId): ?SaidaFrota
    {
        return SaidaFrota::where('ID_VEICULO', $veiculoId)->where('STATUS', 0)->orderByDesc('ID')->first();
    }

    public function saidaAbertaMotorista(int $motoristaId): ?SaidaFrota
    {
        return SaidaFrota::with('veiculo')->where('ID_FUNCIONARIO', $motoristaId)->where('STATUS', 0)->orderByDesc('ID')->first();
    }

    public function saidaFrota(VeiculoFrota $veiculo, mixed $motoristaId, Usuario $por): SaidaFrota
    {
        $motorista = $this->pessoa($motoristaId, 'motorista_id', 'motorista');

        return DB::transaction(function () use ($veiculo, $motorista, $por) {
            $veiculo = VeiculoFrota::whereKey($veiculo->ID)->lockForUpdate()->firstOrFail();
            if (self::frotaDesativada((int) $veiculo->ID)) {
                throw ValidationException::withMessages(['veiculo' => "{$veiculo->NOME} ({$veiculo->PLACA}) está desativado na frota."]);
            }
            if ((int) $veiculo->STATUS !== 0 || $this->saidaAbertaVeiculo((int) $veiculo->ID)) {
                throw ValidationException::withMessages(['veiculo' => "{$veiculo->NOME} ({$veiculo->PLACA}) já está em serviço: registre o retorno antes."]);
            }
            if ($aberta = $this->saidaAbertaMotorista($motorista->id)) {
                throw ValidationException::withMessages(['motorista_id' => "{$motorista->nome} está em serviço com {$aberta->veiculo?->NOME} desde ".$this->hora($aberta->DT_OUT).': registre o retorno antes.']);
            }
            $saida = SaidaFrota::create(['ID_VEICULO' => (int) $veiculo->ID, 'ID_FUNCIONARIO' => $motorista->id, 'DT_OUT' => now(), 'DT_IN' => null,
                'STATUS' => 0, 'RESPONSAVEL' => $por->id, 'DT_ULT_ALTERACAO' => now()]);
            $veiculo->update(['STATUS' => 1, 'RESPONSAVEL' => $por->id, 'DT_ULT_ALT' => now()]);
            $this->evento('PORT005', (int) $saida->ID, 'saida', $por, "{$veiculo->NOME} {$veiculo->PLACA} com {$motorista->nome}");

            return $saida;
        });
    }

    /** Retorno do veículo (a última saída em aberto dele). */
    public function retornoFrota(VeiculoFrota $veiculo, Usuario $por): ?SaidaFrota
    {
        return DB::transaction(function () use ($veiculo, $por) {
            $veiculo = VeiculoFrota::whereKey($veiculo->ID)->lockForUpdate()->firstOrFail();
            $saida = $this->saidaAbertaVeiculo((int) $veiculo->ID);
            if (! $saida && (int) $veiculo->STATUS === 0) {
                throw ValidationException::withMessages(['veiculo' => "{$veiculo->NOME} ({$veiculo->PLACA}) já está na empresa."]);
            }
            $saida?->update(['DT_IN' => now(), 'STATUS' => 1, 'RESPONSAVEL' => $por->id, 'DT_ULT_ALTERACAO' => now()]);
            $veiculo->update(['STATUS' => 0, 'RESPONSAVEL' => $por->id, 'DT_ULT_ALT' => now()]);
            $this->evento('PORT004', (int) $veiculo->ID, 'retorno', $por, $saida ? "saída {$saida->ID}" : 'sem saída aberta no histórico');

            return $saida;
        });
    }

    /** Ids dos veículos da frota desativados (tabela portaria_frota_desativados; a PORT004 não muda). */
    public static function idsFrotaDesativados(): array
    {
        return DB::table('portaria_frota_desativados')->pluck('veiculo_id')->map(fn ($id) => (int) $id)->all();
    }

    public static function frotaDesativada(int $veiculoId): bool
    {
        return DB::table('portaria_frota_desativados')->where('veiculo_id', $veiculoId)->exists();
    }

    /**
     * Corrige o nome e a placa do veículo da frota (administradores; pedido do usuário em 14/12/2026): o MESMO registro
     * (ID e histórico ficam), placa antiga ou Mercosul conferida e sem repetir a de outro veículo.
     */
    public function editarVeiculo(VeiculoFrota $veiculo, array $dados, Usuario $por): VeiculoFrota
    {
        $nome = mb_strtoupper(preg_replace('/\s+/', ' ', trim((string) ($dados['nome'] ?? ''))));
        $placa = CadastroMotoristas::formatarPlaca(trim((string) ($dados['placa'] ?? '')));
        $erros = [];
        if ($nome === '' || mb_strlen($nome) > self::TAMANHO) {
            $erros['nome'] = 'Informe o veículo (até '.self::TAMANHO.' caracteres).';
        }
        if (! CadastroMotoristas::placaValida($placa)) {
            $erros['placa'] = 'Placa inválida: use ABC1234 ou ABC1D23.';
        } elseif (VeiculoFrota::where('ID', '<>', (int) $veiculo->ID)->get(['PLACA'])->contains(fn ($v) => CadastroMotoristas::normalizar($v->PLACA) === CadastroMotoristas::normalizar($placa))) {
            $erros['placa'] = 'Já existe outro veículo da frota com esta placa.';
        }
        if ($erros) {
            throw ValidationException::withMessages($erros);
        }

        return DB::transaction(function () use ($veiculo, $nome, $placa, $por) {
            $veiculo = VeiculoFrota::whereKey($veiculo->ID)->lockForUpdate()->firstOrFail();
            $antes = "{$veiculo->NOME} {$veiculo->PLACA}";
            $veiculo->update(['NOME' => $nome, 'PLACA' => $placa, 'RESPONSAVEL' => $por->id, 'DT_ULT_ALT' => now()]);
            $this->evento('PORT004', (int) $veiculo->ID, 'edicao', $por, "{$antes} → {$nome} {$placa}");

            return $veiculo;
        });
    }

    /** Desativa (sai dos quadros, não sai mais em serviço) ou reativa o veículo da frota. Em serviço não desativa. */
    public function alternarVeiculoFrota(VeiculoFrota $veiculo, bool $ativar, Usuario $por): void
    {
        DB::transaction(function () use ($veiculo, $ativar, $por) {
            $veiculo = VeiculoFrota::whereKey($veiculo->ID)->lockForUpdate()->firstOrFail();
            $desativado = self::frotaDesativada((int) $veiculo->ID);
            if ($ativar === ! $desativado) {
                return; // já está como pedido (clique repetido)
            }
            if ($ativar) {
                DB::table('portaria_frota_desativados')->where('veiculo_id', (int) $veiculo->ID)->delete();
            } else {
                if ((int) $veiculo->STATUS !== 0 || $this->saidaAbertaVeiculo((int) $veiculo->ID)) {
                    throw ValidationException::withMessages(['veiculo' => "{$veiculo->NOME} ({$veiculo->PLACA}) está em serviço: registre o retorno antes de desativar."]);
                }
                DB::table('portaria_frota_desativados')->insert(['veiculo_id' => (int) $veiculo->ID, 'desativado_em' => now(), 'desativado_por_id' => $por->id]);
            }
            $this->evento('PORT004', (int) $veiculo->ID, $ativar ? 'reativacao' : 'desativacao', $por, "{$veiculo->NOME} {$veiculo->PLACA}");
        });
    }

    // ---------------------------------------------------------------- gestores

    /**
     * Como o gestor entra ou sai (pedido do usuário em 30/11/2026: nada digitado solto). Os textos gravados em
     * VEICULO/PLACA seguem o sistema antigo ("ACESSO S/" + "VEÍCULO", "CARONA C/" + nome), para o histórico e os
     * relatórios lerem tudo igual.
     */
    public const MODOS_GESTOR = [
        'veiculo' => 'Com veículo próprio',
        'sem_veiculo' => 'Sem veículo (a pé)',
        'carona' => 'De carona',
        'aplicativo' => 'Táxi / aplicativo',
    ];

    private const SEM_VEICULO = ['ACESSO S/', 'VEÍCULO'];

    private const CARONA = 'CARONA C/';

    private const APLICATIVO = ['TÁXI/APLICATIVO', '-'];

    /** Registro aberto há mais que isso ganha o aviso "a saída nunca foi registrada" na tela do gestor. */
    public const HORAS_GESTOR_ABERTO = 24;

    /**
     * Data de corte (dia LOCAL) da regra "toda entrada precisa da saída" (pedido do usuário em 14/12/2026): entradas
     * sem saída de ANTES deste dia (histórico) são ignoradas; a partir dele, toda entrada aberta conta.
     */
    public const CORTE_GESTORES = '2026-12-14';

    /** Início do dia de corte em UTC (como as datas são gravadas). */
    public static function corteGestores(): Carbon
    {
        return Carbon::parse(self::CORTE_GESTORES, config('oee.fuso_exibicao'))->startOfDay()->utc();
    }

    /** Ações que o porteiro escolhe na tela (a tela manda a que mostrou; o servidor confere com a situação real). */
    public const ACOES_GESTOR = ['entrada' => 'Entrada', 'saida' => 'Saída'];

    /** Texto amigável do que foi gravado em VEICULO/PLACA (telas e relatórios). */
    public static function transporteGestor(?string $veiculo, ?string $placa): string
    {
        $veiculo = trim((string) $veiculo);
        $placa = trim((string) $placa);
        if ($veiculo === '' && $placa === '') {
            return '—';
        }
        if (mb_strtoupper($veiculo) === self::SEM_VEICULO[0]) {
            return 'Sem veículo (a pé)';
        }
        if (mb_strtoupper($veiculo) === self::CARONA) {
            return 'Carona com '.($placa !== '' ? $placa : '—');
        }
        if (mb_strtoupper($veiculo) === self::APLICATIVO[0]) {
            return 'Táxi / aplicativo';
        }

        return trim($veiculo.' '.$placa);
    }

    /**
     * Registro em aberto (entrada sem saída) do gestor desde a data de corte, de qualquer idade (pedido do usuário em
     * 14/12/2026: para cada entrada tem de existir a saída registrada; gestor na empresa não entra de novo e quem saiu
     * não sai de novo). Os abertos de antes do corte (histórico) são ignorados.
     */
    public function gestorNaEmpresa(int $gestorId): ?MovimentoGestor
    {
        return MovimentoGestor::where('ID_FUNC', $gestorId)->where('STATUS', 0)->where('DT_IN', '>=', self::corteGestores())
            ->orderByDesc('DT_IN')->orderByDesc('ID')->first();
    }

    /** Último registro do gestor (para sugerir o mesmo modo e veículo). */
    public function ultimoGestor(int $gestorId): ?MovimentoGestor
    {
        return MovimentoGestor::where('ID_FUNC', $gestorId)->whereNotNull('DT_IN')->orderByDesc('DT_IN')->orderByDesc('ID')->first();
    }

    /**
     * Veículos para escolher: os cadastrados (ativos) e os que ele já usou no histórico com placa válida e ainda não
     * cadastrados (chave "h:<placa>"; ao escolher, entram no cadastro).
     *
     * @return list<array{chave: string, veiculo: string, placa: string, historico: bool}>
     */
    public function veiculosDoGestor(int $gestorId): array
    {
        $lista = [];
        $placas = [];
        // Desativados (cadastrados ou "usados antes" tirados da lista) também bloqueiam a placa no histórico.
        foreach (VeiculoGestor::where('usuario_id', $gestorId)->orderBy('veiculo')->get() as $v) {
            $placas[$v->placa_normalizada] = true;
            if ($v->ativo) {
                $lista[] = ['chave' => (string) $v->id, 'veiculo' => $v->veiculo, 'placa' => $v->placa, 'historico' => false];
            }
        }
        $usados = MovimentoGestor::where('ID_FUNC', $gestorId)->orderByDesc('DT_IN')->limit(200)->get(['VEICULO_IN', 'PLACA_IN', 'VEICULO_OUT', 'PLACA_OUT']);
        foreach ($usados as $m) {
            foreach ([[$m->VEICULO_IN, $m->PLACA_IN], [$m->VEICULO_OUT, $m->PLACA_OUT]] as [$veiculo, $placa]) {
                $norm = CadastroMotoristas::normalizar($placa);
                if ($norm === '' || isset($placas[$norm]) || ! CadastroMotoristas::placaValida($placa) || trim((string) $veiculo) === '') {
                    continue;
                }
                $placas[$norm] = true;
                $lista[] = ['chave' => 'h:'.$norm, 'veiculo' => mb_strtoupper(trim($veiculo)), 'placa' => CadastroMotoristas::formatarPlaca(trim($placa)), 'historico' => true];
            }
        }

        return $lista;
    }

    /** Cadastra um veículo para o gestor (placa conferida; a mesma placa não repete para ele). */
    public function cadastrarVeiculoGestor(mixed $gestorId, array $dados, Usuario $por): VeiculoGestor
    {
        $gestor = $this->pessoa($gestorId, 'gestor_id', 'gestor');
        $veiculo = mb_strtoupper(preg_replace('/\s+/', ' ', trim((string) ($dados['veiculo'] ?? ''))));
        $placa = CadastroMotoristas::formatarPlaca(trim((string) ($dados['placa'] ?? '')));
        $erros = [];
        if ($veiculo === '' || mb_strlen($veiculo) > self::TAMANHO) {
            $erros['novo_veiculo'] = 'Informe o veículo (modelo e cor, até '.self::TAMANHO.' caracteres).';
        }
        if (! CadastroMotoristas::placaValida($placa)) {
            $erros['nova_placa'] = 'Placa inválida: use ABC1234 ou ABC1D23.';
        } elseif (VeiculoGestor::where('usuario_id', $gestor->id)->where('placa_normalizada', CadastroMotoristas::normalizar($placa))->where('ativo', true)->exists()) {
            $erros['nova_placa'] = 'Este veículo já está cadastrado para o gestor: escolha na lista.';
        }
        if ($erros) {
            throw ValidationException::withMessages($erros);
        }
        $item = VeiculoGestor::firstOrNew(['usuario_id' => $gestor->id, 'placa_normalizada' => CadastroMotoristas::normalizar($placa)]);
        $item->fill(['veiculo' => $veiculo, 'placa' => $placa, 'ativo' => true, 'origem' => $dados['origem'] ?? 'portal']);
        $item->criado_por_id ??= $por->id;
        $item->save();
        $this->evento('PORT006', 0, 'cadastro', $por, "veículo do gestor {$gestor->nome}: {$veiculo} {$placa}");

        return $item;
    }

    /**
     * Tira um veículo da lista do gestor (pedido do usuário em 14/12/2026): o cadastrado é desativado; o "usado antes"
     * (chave "h:<placa>") entra no cadastro já DESATIVADO, para não voltar pelo histórico. Nada é apagado; cadastrar a
     * mesma placa de novo reativa.
     */
    public function desativarVeiculoGestor(mixed $gestorId, string $chave, Usuario $por): VeiculoGestor
    {
        $gestor = $this->pessoa($gestorId, 'gestor_id', 'gestor');
        if (str_starts_with($chave, 'h:')) {
            $usado = collect($this->veiculosDoGestor($gestor->id))->firstWhere('chave', $chave);
            if (! $usado) {
                throw ValidationException::withMessages(['veiculo_gestor_id' => 'Este veículo não está na lista do gestor.']);
            }
            $item = VeiculoGestor::firstOrNew(['usuario_id' => $gestor->id, 'placa_normalizada' => CadastroMotoristas::normalizar($usado['placa'])]);
            $item->fill(['veiculo' => $usado['veiculo'], 'placa' => $usado['placa'], 'origem' => 'historico']);
            $item->criado_por_id ??= $por->id;
        } else {
            $item = VeiculoGestor::where('usuario_id', $gestor->id)->where('ativo', true)->find((int) $chave);
            if (! $item) {
                throw ValidationException::withMessages(['veiculo_gestor_id' => 'Este veículo não está na lista do gestor.']);
            }
        }
        $item->ativo = false;
        $item->save();
        $this->evento('PORT006', 0, 'desativacao', $por, "veículo do gestor {$gestor->nome}: {$item->veiculo} {$item->placa}");

        return $item;
    }

    /**
     * Entrada ou saída do gestor. $dados: acao (ACOES_GESTOR, a que a tela mostrou: entrada só de quem está FORA, saída
     * só de quem está NA EMPRESA — nunca duas entradas nem duas saídas seguidas, mesmo com a tela desatualizada ou clique
     * repetido) + modo (MODOS_GESTOR) + veiculo_gestor_id (modo veiculo: id do cadastro ou "h:<placa>" de um usado antes)
     * ou carona_id (modo carona: funcionário).
     */
    public function movimentoGestor(mixed $gestorId, array $dados, Usuario $por): MovimentoGestor
    {
        $gestor = $this->pessoa($gestorId, 'gestor_id', 'gestor');
        $acao = (string) ($dados['acao'] ?? '');
        if (! array_key_exists($acao, self::ACOES_GESTOR)) {
            throw ValidationException::withMessages(['gestor_id' => 'Escolha o gestor de novo e registre a entrada ou a saída.']);
        }
        $this->conferirAcaoGestor($gestor, $acao, $this->gestorNaEmpresa($gestor->id));
        [$veiculo, $placa] = $this->transporteEscolhido($gestor, $dados, $por);

        return DB::transaction(function () use ($gestor, $veiculo, $placa, $por, $acao) {
            Usuario::whereKey($gestor->id)->lockForUpdate()->first();
            $texto = self::transporteGestor($veiculo, $placa);
            $aberto = $this->gestorNaEmpresa($gestor->id);
            $this->conferirAcaoGestor($gestor, $acao, $aberto);
            if ($aberto) {
                // Clique duplo em "Registrar entrada" viraria entrada + saída: no primeiro minuto não registra a saída.
                if (Carbon::parse($aberto->DT_IN, 'UTC')->gt(now()->subMinute())) {
                    throw ValidationException::withMessages(['gestor_id' => "A entrada de {$gestor->nome} foi registrada há menos de 1 minuto. Para a saída, aguarde e tente de novo."]);
                }
                $aberto->update(['VEICULO_OUT' => $veiculo, 'PLACA_OUT' => $placa, 'DT_OUT' => now(), 'STATUS' => 1,
                    'RESPONSAVEL' => $por->id, 'DT_ULT_ALT' => now()]);
                $this->evento('PORT006', (int) $aberto->ID, 'saida', $por, "{$gestor->nome} — {$texto}");

                return $aberto;
            }
            try {
                $movimento = MovimentoGestor::create(['ID_FUNC' => $gestor->id, 'VEICULO_IN' => $veiculo, 'PLACA_IN' => $placa, 'DT_IN' => now(),
                    'VEICULO_OUT' => null, 'PLACA_OUT' => null, 'DT_OUT' => null, 'RESPONSAVEL' => $por->id, 'DT_ULT_ALT' => now(), 'STATUS' => 0]);
            } catch (QueryException $e) {
                // GESTOR_ENTRADA_DUP (mesmo gestor, mesmo instante): clique repetido no botão.
                if (! str_contains($e->getMessage(), 'UNIQUE') && ! in_array((int) ($e->errorInfo[1] ?? 0), [2627, 2601], true)) {
                    throw $e;
                }
                throw ValidationException::withMessages(['gestor_id' => "A entrada de {$gestor->nome} acabou de ser registrada."]);
            }
            $this->evento('PORT006', (int) $movimento->ID, 'entrada', $por, "{$gestor->nome} — {$texto}");

            return $movimento;
        });
    }

    /** Entrada só de quem está fora; saída só de quem está na empresa (a mensagem diz o que já foi registrado). */
    private function conferirAcaoGestor(Usuario $gestor, string $acao, ?MovimentoGestor $aberto): void
    {
        if ($acao === 'entrada' && $aberto) {
            throw ValidationException::withMessages(['gestor_id' => "{$gestor->nome} já está na empresa (entrada em ".$this->hora($aberto->DT_IN).'): registre a saída antes de uma nova entrada.']);
        }
        if ($acao === 'saida' && ! $aberto) {
            $ultimo = $this->ultimoGestor($gestor->id);
            $quando = $ultimo && ! self::vazia($ultimo->DT_OUT) ? ' (saída em '.$this->hora($ultimo->DT_OUT).')' : '';
            throw ValidationException::withMessages(['gestor_id' => "{$gestor->nome} já saiu da empresa{$quando}: registre a entrada antes de uma nova saída."]);
        }
    }

    /** @return array{0: string, 1: ?string} VEICULO e PLACA a gravar, só de escolhas (nada digitado). */
    private function transporteEscolhido(Usuario $gestor, array $dados, Usuario $por): array
    {
        $modo = (string) ($dados['modo'] ?? '');
        switch ($modo) {
            case 'sem_veiculo':
                return self::SEM_VEICULO;
            case 'aplicativo':
                return self::APLICATIVO;
            case 'carona':
                $motorista = $this->pessoa($dados['carona_id'] ?? null, 'carona_id', 'funcionário que deu a carona');
                if ((int) $motorista->id === (int) $gestor->id) {
                    throw ValidationException::withMessages(['carona_id' => 'Escolha quem deu a carona (outra pessoa).']);
                }

                return [self::CARONA, mb_substr(mb_strtoupper($motorista->nome), 0, self::TAMANHO)];
            case 'veiculo':
                $chave = (string) ($dados['veiculo_gestor_id'] ?? '');
                if (str_starts_with($chave, 'h:')) {
                    // Veículo usado antes (histórico): entra no cadastro do gestor e passa a valer.
                    $usado = collect($this->veiculosDoGestor($gestor->id))->firstWhere('chave', $chave);
                    if (! $usado) {
                        throw ValidationException::withMessages(['veiculo_gestor_id' => 'Escolha um dos veículos do gestor.']);
                    }
                    $item = $this->cadastrarVeiculoGestor($gestor->id, ['veiculo' => $usado['veiculo'], 'placa' => $usado['placa'], 'origem' => 'historico'], $por);
                } else {
                    $item = $chave !== '' ? VeiculoGestor::where('usuario_id', $gestor->id)->where('ativo', true)->find((int) $chave) : null;
                }
                if (! $item) {
                    throw ValidationException::withMessages(['veiculo_gestor_id' => 'Escolha um dos veículos do gestor (ou cadastre o veículo).']);
                }

                return [$item->veiculo, $item->placa];
            default:
                throw ValidationException::withMessages(['modo' => 'Escolha como o gestor está entrando ou saindo.']);
        }
    }

    // ---------------------------------------------------------------- notas fiscais

    /** Texto gravado em PORT007.VEICULO quando a nota vem em mãos (sem veículo). */
    public const NF_EM_MAOS = 'NF EM MÃOS';

    /** Chave da NF-e (44 dígitos) com o dígito verificador certo (módulo 11). */
    public static function chaveValida(?string $chave): bool
    {
        $chave = preg_replace('/\D/', '', (string) $chave);
        if (strlen($chave) !== 44) {
            return false;
        }
        $soma = 0;
        $peso = 2;
        for ($i = 42; $i >= 0; $i--) {
            $soma += (int) $chave[$i] * $peso;
            $peso = $peso === 9 ? 2 : $peso + 1;
        }
        $dv = 11 - ($soma % 11);

        return ($dv >= 10 ? 0 : $dv) === (int) $chave[43];
    }

    /** @return array{cnpj: string, numero: int} CNPJ do emitente e número da nota tirados da chave */
    public static function dadosDaChave(string $chave): array
    {
        $chave = preg_replace('/\D/', '', $chave);

        return ['cnpj' => substr($chave, 6, 14), 'numero' => (int) substr($chave, 25, 9)];
    }

    /**
     * Fornecedor do CNPJ (só dígitos): o do cadastro da Portaria ou, se ainda não está lá, o nome mais recente das
     * notas antigas com esse CNPJ. Null = fornecedor novo (a entrada exige o cadastro do nome). `confirmado` = o nome
     * já foi corrigido (ou digitado pelo porteiro no cadastro) e não se corrige mais na entrada (16/12/2026).
     *
     * @return array{nome: string, cadastrado: bool, confirmado: bool}|null
     */
    public function fornecedorDoCnpj(string $cnpj): ?array
    {
        $cnpj = preg_replace('/\D/', '', $cnpj);
        if (strlen($cnpj) !== 14) {
            return null;
        }
        if ($cadastro = FornecedorPortaria::where('cnpj', $cnpj)->first()) {
            return ['nome' => $cadastro->nome, 'cadastrado' => true, 'confirmado' => $cadastro->confirmado()];
        }
        $formatado = substr($cnpj, 0, 2).'.'.substr($cnpj, 2, 3).'.'.substr($cnpj, 5, 3).'/'.substr($cnpj, 8, 4).'-'.substr($cnpj, 12, 2);
        $nome = NotaFiscalPortaria::query()->whereIn('CNPJ', [$cnpj, $formatado])->whereNotNull('FORNECEDOR')->where('FORNECEDOR', '<>', '')
            ->orderByDesc('ID')->value('FORNECEDOR');
        $nome = $nome !== null ? mb_strtoupper(trim($nome)) : '';

        return $nome !== '' ? ['nome' => mb_substr($nome, 0, self::TAMANHO), 'cadastrado' => false, 'confirmado' => false] : null;
    }

    /**
     * Quem pode corrigir o nome do fornecedor na entrada (pedido do usuário em 16/12/2026): nome ainda não confirmado =
     * quem registra a nota (uma vez só); já confirmado = só quem tem `portaria_remover` (Administrador de Tecnologia),
     * com motivo. O CNPJ nunca se corrige: vem da chave.
     */
    public static function podeCorrigirFornecedor(?array $fornecedor, ?Usuario $usuario): bool
    {
        if (! $fornecedor) {
            return false;
        }

        return ! $fornecedor['confirmado'] || ($usuario?->pode('portaria_remover') ?? false);
    }

    /** Nome do fornecedor como é gravado: maiúsculas, espaços simples. */
    public static function nomeFornecedor(mixed $nome): string
    {
        return mb_strtoupper(preg_replace('/\s+/', ' ', trim((string) $nome)));
    }

    /**
     * Leitura da chave da NF-e na tela (antes de gravar): número e CNPJ tirados da chave, nome do fornecedor (ou null =
     * cadastrar) e se a nota já foi registrada.
     */
    public function consultarChave(string $chave, ?Usuario $usuario = null): array
    {
        $chave = preg_replace('/\D/', '', $chave);
        if (! self::chaveValida($chave)) {
            return ['valida' => false, 'erro' => 'Chave da NF-e inválida (44 dígitos, confira a leitura).'];
        }
        $dados = self::dadosDaChave($chave);
        $registrada = NotaFiscalPortaria::where('CHAVE_NFE', $chave)->where('STATUS', '<>', 9)->exists();

        $fornecedor = $this->fornecedorDoCnpj($dados['cnpj']);

        return ['valida' => true, 'numero' => $dados['numero'], 'cnpj' => $dados['cnpj'],
            'fornecedor' => $fornecedor['nome'] ?? null,
            'fornecedor_confirmado' => (bool) ($fornecedor['confirmado'] ?? false),
            'pode_corrigir' => self::podeCorrigirFornecedor($fornecedor, $usuario),
            'registrada' => $registrada, 'erro' => $registrada ? 'Esta nota já foi registrada.' : null];
    }

    /**
     * Entrada do motorista com uma ou mais notas (uma linha da PORT007 por nota, como no sistema antigo). Pedido do
     * usuário em 11/12/2026: cada nota vem SÓ da chave da NF-e (número e CNPJ tirados dela; fornecedor pelo CNPJ e, se
     * não existir, o nome informado vira o cadastro); responsável pela visita obrigatório; o motorista também entra como
     * VISITA (PORT003, motivo "Entrega", empresa = fornecedor da 1ª nota) e a saída é dada como a de qualquer visita.
     */
    public function entradaNotas(array $dados, Usuario $por): array
    {
        $motorista = isset($dados['motorista_id']) ? Motorista::where('ativo', true)->find((int) $dados['motorista_id']) : null;
        // "Nota fiscal em mãos" (14/12/2026): sem veículo; VEICULO = NF EM MÃOS e a nota marcada em portaria_notas_em_maos.
        $emMaos = filter_var($dados['em_maos'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $veiculo = $emMaos ? null : $motorista?->veiculosAtivos()->whereKey((int) ($dados['veiculo_id'] ?? 0))->first();
        $erros = [];
        if (! $motorista) {
            $erros['motorista_id'] = 'Escolha o motorista (ou cadastre antes).';
        } elseif (! $veiculo && ! $emMaos) {
            $erros['veiculo_id'] = 'Escolha o veículo do motorista.';
        }
        try {
            $responsavel = $this->pessoa($dados['responsavel_id'] ?? null, 'responsavel_id', 'responsável pela visita');
        } catch (ValidationException $e) {
            $erros += $e->errors();
            $responsavel = null;
        }

        $notas = [];
        $chaves = [];
        foreach (array_values($dados['notas'] ?? []) as $i => $n) {
            // Chave: só números (os espaços do DANFE saem ao gravar); letra ou outro sinal = recusa, nunca "linha vazia".
            $chave = preg_replace('/\s+/', '', (string) ($n['chave'] ?? ''));
            $nomeInformado = self::nomeFornecedor($n['fornecedor'] ?? '');
            if ($chave === '' && $nomeInformado === '') {
                continue; // linha vazia
            }
            if ($chave !== '' && ! ctype_digit($chave)) {
                $erros["notas.{$i}.chave"] = 'A chave da NF-e tem só números (44 dígitos).';

                continue;
            }
            if (! self::chaveValida($chave)) {
                $erros["notas.{$i}.chave"] = 'Leia ou digite a chave da NF-e (44 dígitos, confira a leitura).';

                continue;
            }
            if (isset($chaves[$chave]) || NotaFiscalPortaria::where('CHAVE_NFE', $chave)->where('STATUS', '<>', 9)->exists()) {
                $erros["notas.{$i}.chave"] = 'Esta nota já foi registrada.';

                continue;
            }
            $chaves[$chave] = true;
            $daChave = self::dadosDaChave($chave);
            $fornecedor = $this->fornecedorDoCnpj($daChave['cnpj']);
            $correcao = null;
            if (! $fornecedor) {
                if ($nomeInformado === '' || mb_strlen($nomeInformado) > self::TAMANHO) {
                    $erros["notas.{$i}.fornecedor"] = 'Fornecedor não cadastrado: informe o nome (até '.self::TAMANHO.' caracteres).';

                    continue;
                }
                $fornecedor = ['nome' => $nomeInformado, 'cadastrado' => false, 'confirmado' => false, 'novo' => true];
            } elseif (filter_var($n['corrigir_nome'] ?? false, FILTER_VALIDATE_BOOLEAN) && $nomeInformado !== $fornecedor['nome']) {
                // Correção do nome (16/12/2026): uma vez só; depois, só o Administrador de Tecnologia, com motivo.
                $motivo = trim((string) ($n['motivo_correcao'] ?? ''));
                if ($nomeInformado === '' || mb_strlen($nomeInformado) > self::TAMANHO) {
                    $erros["notas.{$i}.fornecedor"] = 'Informe o nome correto do fornecedor (até '.self::TAMANHO.' caracteres).';

                    continue;
                }
                if (! self::podeCorrigirFornecedor($fornecedor, $por)) {
                    $erros["notas.{$i}.fornecedor"] = 'O nome deste fornecedor já foi confirmado e não pode mais ser alterado. Fale com o Administrador de Tecnologia.';

                    continue;
                }
                if ($fornecedor['confirmado'] && ($motivo === '' || mb_strlen($motivo) > 150)) {
                    $erros["notas.{$i}.motivo_correcao"] = 'O nome já estava confirmado: informe o motivo da nova correção (até 150 caracteres).';

                    continue;
                }
                $correcao = ['nome' => $nomeInformado, 'motivo' => $motivo];
            }
            // Mesmo CNPJ em duas notas da entrada, as duas com correção: o nome tem de ser um só (a correção de uma vale
            // para todas as notas do CNPJ).
            foreach ($notas as $outra) {
                if ($outra['cnpj'] === $daChave['cnpj'] && $correcao && $outra['correcao']
                    && $correcao['nome'] !== $outra['correcao']['nome']) {
                    $erros["notas.{$i}.fornecedor"] = 'Outra nota desta entrada é do mesmo CNPJ com outro nome: deixe o nome igual nas duas.';

                    continue 2;
                }
            }
            $notas[] = ['chave' => $chave, 'numero' => $daChave['numero'], 'cnpj' => $daChave['cnpj'], 'fornecedor' => $fornecedor, 'correcao' => $correcao];
        }
        if ($notas === [] && ! $erros) {
            $erros['notas'] = 'Leia a chave de pelo menos uma nota fiscal.';
        }
        if ($erros) {
            throw ValidationException::withMessages($erros);
        }

        return DB::transaction(function () use ($motorista, $veiculo, $emMaos, $responsavel, $notas, $por) {
            Motorista::whereKey($motorista->id)->lockForUpdate()->first();
            if ($this->notasAbertasDoMotorista($motorista->rg)->exists()) {
                throw ValidationException::withMessages(['motorista_id' => "{$motorista->nome} ainda está na empresa (entrada anterior sem saída): registre a saída antes."]);
            }
            // Conferida de novo dentro da transação: duas telas gravando a mesma nota ao mesmo tempo não duplicam.
            if ($repetida = NotaFiscalPortaria::whereIn('CHAVE_NFE', array_column($notas, 'chave'))->where('STATUS', '<>', 9)->value('NR_NF')) {
                throw ValidationException::withMessages(['notas' => "A nota {$repetida} acabou de ser registrada por outra tela: confira o Fluxo do dia."]);
            }
            // Nome final de cada CNPJ, gravado com o cadastro TRAVADO (a correção é conferida de novo aqui: duas telas
            // ao mesmo tempo não corrigem duas vezes).
            $nomes = [];
            foreach ($notas as $n) {
                if (! isset($nomes[$n['cnpj']]) || $n['correcao']) {
                    $nomes[$n['cnpj']] = $this->gravarFornecedor($n, $por);
                }
            }
            foreach ($notas as $k => $n) {
                $notas[$k]['fornecedor']['nome'] = $nomes[$n['cnpj']];
            }
            $visitante = $this->visitanteDoMotorista($motorista, $notas[0]['fornecedor']['nome'], $por);
            if ($aberta = $this->visitaAberta((int) $visitante->ID)) {
                throw ValidationException::withMessages(['motorista_id' => "{$motorista->nome} já está na empresa como visita desde ".$this->hora($aberta->DT_IN).': registre a saída em Visitas antes.']);
            }
            $agora = now();
            $visita = Visita::create(['ID_VISITANTE' => (int) $visitante->ID, 'ID_EMPRESA' => (int) $this->empresaDoNome($notas[0]['fornecedor']['nome'], $por)->ID,
                'ID_RESPONSAVEL' => $responsavel->id, 'DT_IN' => $agora, 'DT_OUT' => null, 'STATUS' => 0, 'RESPONSAVEL' => $por->id,
                'DT_ULT_ALTERACAO' => $agora, 'MOTIVO' => 'Entrega']);
            $this->evento('PORT003', (int) $visita->ID, 'entrada', $por, "{$motorista->nome} (notas fiscais) → {$responsavel->nome}");

            $gravadas = [];
            foreach ($notas as $n) {
                $nota = NotaFiscalPortaria::create(['DATA_IN' => $agora, 'USER_IN' => $por->id, 'DATA_OUT' => null, 'USER_ALT' => null,
                    'RG_MOTO' => $motorista->rg, 'NOME_MOTORISTA' => $motorista->nome, 'VEICULO' => $emMaos ? self::NF_EM_MAOS : $veiculo->veiculo, 'PLACA_VEICULO' => $emMaos ? '' : $veiculo->placa,
                    'FORNECEDOR' => $n['fornecedor']['nome'], 'RESPONSAVEL' => mb_substr((string) $responsavel->nome, 0, self::TAMANHO),
                    'NR_NF' => $n['numero'], 'CHAVE_NFE' => $n['chave'], 'MATERIAL_DEVOLVIDO' => 'N', 'STATUS' => 0,
                    'CNPJ' => $n['cnpj'], 'CD_FORNECEDOR' => null]);
                DB::table('portaria_nota_visitas')->insert(['nota_id' => (int) $nota->ID, 'visita_id' => (int) $visita->ID, 'criado_em' => $agora]);
                if ($emMaos) {
                    DB::table('portaria_notas_em_maos')->insert(['nota_id' => (int) $nota->ID, 'criado_em' => $agora, 'criado_por_id' => $por->id]);
                }
                $this->evento('PORT007', (int) $nota->ID, 'entrada', $por, "NF {$n['numero']} {$n['fornecedor']['nome']}".($emMaos ? ' (em mãos)' : ''));
                $gravadas[] = $nota;
            }

            return $gravadas;
        });
    }

    /**
     * Cadastro do fornecedor da nota dentro da transação da entrada, com a linha travada; devolve o nome que vai para a
     * nota. CNPJ novo = cadastro com o nome digitado (já confirmado); nome das notas antigas = cadastro sem confirmar;
     * correção = troca o nome UMA vez e confirma (já confirmado: só quem pode, com motivo). As notas antigas
     * (PORT007.FORNECEDOR) nunca mudam; a troca fica em `portaria_eventos`.
     */
    private function gravarFornecedor(array $nota, Usuario $por): string
    {
        $cadastro = FornecedorPortaria::where('cnpj', $nota['cnpj'])->lockForUpdate()->first();
        $correcao = $nota['correcao'];
        $agora = now();
        if (! $cadastro) {
            $nome = $correcao['nome'] ?? $nota['fornecedor']['nome'];
            $confirmado = ! empty($nota['fornecedor']['novo']) || $correcao;
            try {
                $cadastro = FornecedorPortaria::create(['cnpj' => $nota['cnpj'], 'nome' => $nome,
                    'origem' => empty($nota['fornecedor']['novo']) ? 'historico' : 'portal',
                    'nome_confirmado_em' => $confirmado ? $agora : null, 'nome_confirmado_por_id' => $confirmado ? $por->id : null]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['notas' => "O fornecedor do CNPJ {$nota['cnpj']} acabou de ser cadastrado por outra tela: registre de novo."]);
            }
            if ($correcao) {
                $this->evento(self::EVENTO_FORNECEDOR, (int) $cadastro->id, 'corrigir_nome', $por,
                    "CNPJ {$nota['cnpj']}: {$nota['fornecedor']['nome']} → {$nome}".($correcao['motivo'] !== '' ? " (motivo: {$correcao['motivo']})" : ''));
            }

            return $cadastro->nome;
        }
        if (! $correcao || $correcao['nome'] === $cadastro->nome) {
            return $cadastro->nome;
        }
        $jaConfirmado = $cadastro->confirmado();
        if ($jaConfirmado && ! $por->pode('portaria_remover')) {
            throw ValidationException::withMessages(['notas' => "O nome do fornecedor do CNPJ {$nota['cnpj']} acabou de ser confirmado ({$cadastro->nome}): leia a chave de novo."]);
        }
        if ($jaConfirmado && $correcao['motivo'] === '') {
            throw ValidationException::withMessages(['notas' => 'O nome já estava confirmado: informe o motivo da nova correção.']);
        }
        $antes = $cadastro->nome;
        $cadastro->update(['nome' => $correcao['nome'], 'nome_confirmado_em' => $agora, 'nome_confirmado_por_id' => $por->id]);
        $this->evento(self::EVENTO_FORNECEDOR, (int) $cadastro->id, $jaConfirmado ? 'recorrigir_nome' : 'corrigir_nome', $por,
            "CNPJ {$nota['cnpj']}: {$antes} → {$correcao['nome']}".($correcao['motivo'] !== '' ? " (motivo: {$correcao['motivo']})" : ''));

        return $cadastro->nome;
    }

    /**
     * Correção do nome do fornecedor pela tela Portaria › Fornecedores (pedido do usuário em 16/12/2026): só quem tem
     * `portaria_remover` (Administrador de Tecnologia), SEM precisar dar entrada numa nota, sempre com motivo. Vale para
     * qualquer CNPJ que já tenha notas (cadastrado ou só nas notas antigas); o CNPJ nunca muda; as notas já gravadas
     * não mudam; a troca fica em `portaria_eventos`. Mesma gravação da entrada (`gravarFornecedor`, cadastro travado).
     */
    public function corrigirFornecedor(string $cnpj, mixed $nome, mixed $motivo, Usuario $por): string
    {
        if (! $por->pode('portaria_remover')) {
            throw ValidationException::withMessages(['nome' => 'Só o Administrador de Tecnologia corrige o nome do fornecedor por aqui.']);
        }
        $cnpj = preg_replace('/\D/', '', $cnpj);
        $fornecedor = $this->fornecedorDoCnpj($cnpj);
        if (! $fornecedor) {
            throw ValidationException::withMessages(['cnpj' => 'CNPJ sem notas na Portaria: o fornecedor é cadastrado na entrada da primeira nota.']);
        }
        $nome = self::nomeFornecedor($nome);
        $motivo = trim((string) $motivo);
        $erros = [];
        if ($nome === '' || mb_strlen($nome) > self::TAMANHO) {
            $erros['nome'] = 'Informe o nome correto do fornecedor (até '.self::TAMANHO.' caracteres).';
        } elseif ($nome === $fornecedor['nome']) {
            $erros['nome'] = 'O nome já é este: nada a corrigir.';
        }
        if ($motivo === '' || mb_strlen($motivo) > 150) {
            $erros['motivo'] = 'Informe o motivo da correção (até 150 caracteres).';
        }
        if ($erros) {
            throw ValidationException::withMessages($erros);
        }

        return DB::transaction(fn () => $this->gravarFornecedor(['cnpj' => $cnpj, 'fornecedor' => $fornecedor,
            'correcao' => ['nome' => $nome, 'motivo' => $motivo]], $por));
    }

    /** Notas ainda na empresa do motorista (RG), das últimas 24 h: as abertas mais antigas do histórico não travam. */
    private function notasAbertasDoMotorista(string $rg)
    {
        return NotaFiscalPortaria::where('RG_MOTO', $rg)->where('STATUS', 0)->where('DATA_IN', '>=', now()->subDay());
    }

    /**
     * Motoristas (por RG) que ainda estão na empresa com notas: RG => entrada mais antiga em aberto (mesma regra de
     * `notasAbertasDoMotorista`). Usado na busca da tela para não deixar escolher quem não saiu.
     *
     * @param  array<int, string>  $rgs
     * @return array<string, mixed>
     */
    public function motoristasNaEmpresa(array $rgs): array
    {
        $rgs = array_values(array_unique(array_filter(array_map('strval', $rgs), fn ($rg) => $rg !== '')));
        if ($rgs === []) {
            return [];
        }

        return NotaFiscalPortaria::query()->whereIn('RG_MOTO', $rgs)->where('STATUS', 0)->where('DATA_IN', '>=', now()->subDay())
            ->groupBy('RG_MOTO')->selectRaw('RG_MOTO, MIN(DATA_IN) as entrada')->pluck('entrada', 'RG_MOTO')->all();
    }

    /** Visitante (PORT001) do motorista pelo RG; sem cadastro, cria com o nome do motorista e a empresa = fornecedor. */
    private function visitanteDoMotorista(Motorista $motorista, string $fornecedor, Usuario $por): Visitante
    {
        if ($visitante = $this->visitantePorRg($motorista->rg)) {
            return $visitante;
        }
        $visitante = Visitante::create(['RG' => $motorista->rg, 'NOME' => mb_substr($motorista->nome, 0, self::TAMANHO),
            'ID_EMPRESA' => (int) $this->empresaDoNome($fornecedor, $por)->ID, 'FOTO' => null, 'TELEFONE' => $motorista->telefone ?: null,
            'EMAIL' => null, 'RESP' => $por->id, 'DT_ULT_ATUIALIZAO' => now()]);
        $this->evento('PORT001', (int) $visitante->ID, 'cadastro', $por, "{$motorista->nome} (motorista das notas fiscais)");

        return $visitante;
    }

    /** Empresa (PORT002) pelo nome; cria se ainda não existe. */
    private function empresaDoNome(string $nome, Usuario $por): EmpresaVisitante
    {
        $nome = mb_substr(mb_strtoupper(preg_replace('/\s+/', ' ', trim($nome))), 0, self::TAMANHO);
        $coluna = DB::getQueryGrammar()->wrap('NOME');

        return EmpresaVisitante::whereRaw("UPPER(RTRIM({$coluna})) = ?", [$nome])->first() ?? $this->cadastrarEmpresa($nome, $por);
    }

    /**
     * Saída do motorista: todas as notas da mesma entrada (mesmo RG e mesmo horário) que ainda estão na empresa e a
     * visita ligada a elas (regra única com a saída da visita).
     */
    public function saidaNotas(NotaFiscalPortaria $nota, Usuario $por): int
    {
        return DB::transaction(function () use ($nota, $por) {
            $notas = NotaFiscalPortaria::where('RG_MOTO', $nota->RG_MOTO)->where('DATA_IN', $nota->DATA_IN)->where('STATUS', 0)->lockForUpdate()->get();
            if ($notas->isEmpty()) {
                throw ValidationException::withMessages(['nota' => 'A saída deste motorista já foi liberada.']);
            }
            $this->fecharNotas($notas, $por);
            $visitas = DB::table('portaria_nota_visitas')->whereIntegerInRaw('nota_id', $notas->map(fn ($n) => (int) $n->ID)->all())
                ->distinct()->pluck('visita_id')->map(fn ($id) => (int) $id)->all();
            foreach (Visita::whereIntegerInRaw('ID', $visitas)->where('STATUS', 0)->lockForUpdate()->get() as $visita) {
                $visita->update(['DT_OUT' => now(), 'STATUS' => 1, 'RESPONSAVEL' => $por->id, 'DT_ULT_ALTERACAO' => now()]);
                $this->evento('PORT003', (int) $visita->ID, 'saida', $por, 'Saída pelas notas fiscais');
            }

            return $notas->count();
        });
    }

    private function fecharNotas($notas, Usuario $por): void
    {
        foreach ($notas as $n) {
            $n->update(['DATA_OUT' => now(), 'USER_ALT' => $por->id, 'STATUS' => 1]);
            $this->evento('PORT007', (int) $n->ID, 'saida', $por);
        }
    }

    /** Excluir nota (só o Administrador de Tecnologia): STATUS 9, nada é apagado. */
    public function excluirNota(NotaFiscalPortaria $nota, string $motivo, Usuario $por): void
    {
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw ValidationException::withMessages(['motivo' => 'Informe o motivo da exclusão.']);
        }
        if ((int) $nota->STATUS === 9) {
            throw ValidationException::withMessages(['nota' => 'Esta nota já está excluída.']);
        }
        $nota->update(['STATUS' => 9, 'USER_ALT' => $por->id]);
        $this->evento('PORT007', (int) $nota->ID, 'exclusao', $por, mb_substr($motivo, 0, 255));
    }

    // ---------------------------------------------------------------- apoio

    public function evento(string $tabela, int $registroId, string $acao, ?Usuario $por, ?string $detalhe = null): void
    {
        // Tamanho das colunas (tabela 10, acao 30): o SQLite dos testes não confere e o SQL Server recusa (erro 500 de
        // 16/12/2026). Conferido aqui para o teste falhar antes do servidor.
        if (strlen($tabela) > 10 || strlen($acao) > 30) {
            throw new \LogicException("portaria_eventos: tabela '{$tabela}' (máx. 10) ou ação '{$acao}' (máx. 30) grande demais.");
        }
        DB::table('portaria_eventos')->insert(['tabela' => $tabela, 'registro_id' => $registroId, 'acao' => $acao,
            'detalhe' => $detalhe !== null ? mb_substr($detalhe, 0, 255) : null, 'usuario_id' => $por?->id,
            'ip' => request()?->ip(), 'em' => now()]);
    }

    /** Data/hora "vazia" da Intranet (1900-01-01) ou em branco. */
    public static function vazia(mixed $valor): bool
    {
        return $valor === null || $valor === '' || Carbon::parse($valor)->year <= 1900;
    }

    /** Tempo entre a entrada e a saída (ou até agora): "2 h 05 min", "35 min", "3 d 4 h". */
    public static function duracao(mixed $inicio, mixed $fim = null): string
    {
        if (self::vazia($inicio)) {
            return '-';
        }
        $fim = self::vazia($fim) ? now() : Carbon::parse($fim, 'UTC');
        $minutos = max(0, (int) Carbon::parse($inicio, 'UTC')->diffInMinutes($fim));
        if ($minutos >= 1440) {
            return intdiv($minutos, 1440).' d '.intdiv($minutos % 1440, 60).' h';
        }

        return $minutos >= 60 ? intdiv($minutos, 60).' h '.str_pad((string) ($minutos % 60), 2, '0', STR_PAD_LEFT).' min' : $minutos.' min';
    }

    private function hora(mixed $valor): string
    {
        return self::vazia($valor) ? '-' : Carbon::parse($valor, 'UTC')->setTimezone(config('oee.fuso_exibicao'))->format('d/m/Y H:i');
    }
}
