<?php

namespace App\Services\Portaria;

use App\Models\Portaria\EmpresaVisitante;
use App\Models\Portaria\Motorista;
use App\Models\Portaria\MovimentoGestor;
use App\Models\Portaria\NotaFiscalPortaria;
use App\Models\Portaria\SaidaFrota;
use App\Models\Portaria\VeiculoFrota;
use App\Models\Portaria\Visita;
use App\Models\Portaria\Visitante;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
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

    // ---------------------------------------------------------------- gestores

    /** Registro em aberto (na empresa) do gestor, se houver. */
    public function gestorNaEmpresa(int $gestorId): ?MovimentoGestor
    {
        return MovimentoGestor::where('ID_FUNC', $gestorId)->where('STATUS', 0)->orderByDesc('ID')->first();
    }

    /** Último registro do gestor (para trazer o veículo e a placa). */
    public function ultimoGestor(int $gestorId): ?MovimentoGestor
    {
        return MovimentoGestor::where('ID_FUNC', $gestorId)->orderByDesc('DT_IN')->orderByDesc('ID')->first();
    }

    /** Entrada ou saída do gestor, conforme ele está fora ou na empresa. */
    public function movimentoGestor(mixed $gestorId, array $dados, Usuario $por): MovimentoGestor
    {
        $gestor = $this->pessoa($gestorId, 'gestor_id', 'gestor');
        $veiculo = mb_strtoupper(preg_replace('/\s+/', ' ', trim((string) ($dados['veiculo'] ?? ''))));
        $placa = CadastroMotoristas::formatarPlaca(trim((string) ($dados['placa'] ?? '')));
        $erros = [];
        if ($veiculo === '' || mb_strlen($veiculo) > self::TAMANHO) {
            $erros['veiculo'] = 'Informe o veículo (até '.self::TAMANHO.' caracteres).';
        }
        if (! CadastroMotoristas::placaValida($placa)) {
            $erros['placa'] = 'Placa inválida: use ABC1234 ou ABC1D23.';
        }
        if ($erros) {
            throw ValidationException::withMessages($erros);
        }

        return DB::transaction(function () use ($gestor, $veiculo, $placa, $por) {
            Usuario::whereKey($gestor->id)->lockForUpdate()->first();
            if ($aberto = $this->gestorNaEmpresa($gestor->id)) {
                $aberto->update(['VEICULO_OUT' => $veiculo, 'PLACA_OUT' => $placa, 'DT_OUT' => now(), 'STATUS' => 1,
                    'RESPONSAVEL' => $por->id, 'DT_ULT_ALT' => now()]);
                $this->evento('PORT006', (int) $aberto->ID, 'saida', $por, "{$gestor->nome} {$veiculo} {$placa}");

                return $aberto;
            }
            $movimento = MovimentoGestor::create(['ID_FUNC' => $gestor->id, 'VEICULO_IN' => $veiculo, 'PLACA_IN' => $placa, 'DT_IN' => now(),
                'VEICULO_OUT' => null, 'PLACA_OUT' => null, 'DT_OUT' => null, 'RESPONSAVEL' => $por->id, 'DT_ULT_ALT' => now(), 'STATUS' => 0]);
            $this->evento('PORT006', (int) $movimento->ID, 'entrada', $por, "{$gestor->nome} {$veiculo} {$placa}");

            return $movimento;
        });
    }

    // ---------------------------------------------------------------- notas fiscais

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

    /** Fornecedores já digitados nas notas (lista de sugestões; não há vínculo com o cadastro do Protheus). */
    public function fornecedores(): array
    {
        return Cache::remember('portaria.fornecedores', 600, fn () => NotaFiscalPortaria::query()
            ->whereNotNull('FORNECEDOR')->where('FORNECEDOR', '<>', '')->distinct()->orderBy('FORNECEDOR')
            ->pluck('FORNECEDOR')->map(fn ($f) => trim($f))->unique()->values()->all());
    }

    /** Entrada do motorista com uma ou mais notas (uma linha da PORT007 por nota, como no sistema antigo). */
    public function entradaNotas(array $dados, Usuario $por): array
    {
        $motorista = isset($dados['motorista_id']) ? Motorista::where('ativo', true)->find((int) $dados['motorista_id']) : null;
        $veiculo = $motorista?->veiculosAtivos()->whereKey((int) ($dados['veiculo_id'] ?? 0))->first();
        $erros = [];
        if (! $motorista) {
            $erros['motorista_id'] = 'Escolha o motorista (ou cadastre antes).';
        } elseif (! $veiculo) {
            $erros['veiculo_id'] = 'Escolha o veículo do motorista.';
        }
        $responsavel = trim((string) ($dados['responsavel'] ?? ''));
        if (mb_strlen($responsavel) > self::TAMANHO) {
            $erros['responsavel'] = 'O responsável tem no máximo '.self::TAMANHO.' caracteres.';
        }

        $notas = [];
        $chaves = [];
        foreach (array_values($dados['notas'] ?? []) as $i => $n) {
            $chave = preg_replace('/\D/', '', (string) ($n['chave'] ?? ''));
            $numero = preg_replace('/\D/', '', (string) ($n['numero'] ?? ''));
            $fornecedor = mb_strtoupper(preg_replace('/\s+/', ' ', trim((string) ($n['fornecedor'] ?? ''))));
            $cnpj = preg_replace('/\D/', '', (string) ($n['cnpj'] ?? ''));
            if ($chave === '' && $numero === '' && $fornecedor === '') {
                continue; // linha vazia
            }
            if ($chave !== '') {
                if (! self::chaveValida($chave)) {
                    $erros["notas.{$i}.chave"] = 'Chave da NF-e inválida (44 dígitos, confira a leitura).';
                } elseif (isset($chaves[$chave]) || NotaFiscalPortaria::where('CHAVE_NFE', $chave)->where('STATUS', '<>', 9)->exists()) {
                    $erros["notas.{$i}.chave"] = 'Esta nota já foi registrada.';
                } else {
                    $daChave = self::dadosDaChave($chave);
                    $numero = $numero !== '' ? $numero : (string) $daChave['numero'];
                    $cnpj = $cnpj !== '' ? $cnpj : $daChave['cnpj'];
                }
                $chaves[$chave] = true;
            }
            if ($numero === '' || strlen($numero) > 10) {
                $erros["notas.{$i}.numero"] = 'Informe o número da nota (só números).';
            }
            if ($fornecedor === '' || mb_strlen($fornecedor) > self::TAMANHO) {
                $erros["notas.{$i}.fornecedor"] = 'Informe o fornecedor (até '.self::TAMANHO.' caracteres).';
            }
            $notas[] = ['chave' => $chave ?: null, 'numero' => (int) $numero, 'fornecedor' => $fornecedor, 'cnpj' => $cnpj ?: null,
                'devolvido' => ! empty($n['devolvido'])];
        }
        if ($notas === [] && ! isset($erros['motorista_id'])) {
            $erros['notas'] = 'Informe pelo menos uma nota fiscal.';
        }
        if ($erros) {
            throw ValidationException::withMessages($erros);
        }

        return DB::transaction(function () use ($motorista, $veiculo, $responsavel, $notas, $por) {
            Motorista::whereKey($motorista->id)->lockForUpdate()->first();
            if (NotaFiscalPortaria::where('RG_MOTO', $motorista->rg)->where('STATUS', 0)->exists()) {
                throw ValidationException::withMessages(['motorista_id' => "{$motorista->nome} já está na empresa com notas aguardando saída: registre a saída antes."]);
            }
            $agora = now();
            $gravadas = [];
            foreach ($notas as $n) {
                $nota = NotaFiscalPortaria::create(['DATA_IN' => $agora, 'USER_IN' => $por->id, 'DATA_OUT' => null, 'USER_ALT' => null,
                    'RG_MOTO' => $motorista->rg, 'NOME_MOTORISTA' => $motorista->nome, 'VEICULO' => $veiculo->veiculo, 'PLACA_VEICULO' => $veiculo->placa,
                    'FORNECEDOR' => $n['fornecedor'], 'RESPONSAVEL' => $responsavel ?: null, 'NR_NF' => $n['numero'], 'CHAVE_NFE' => $n['chave'],
                    'MATERIAL_DEVOLVIDO' => $n['devolvido'] ? 'S' : 'N', 'STATUS' => 0, 'CNPJ' => $n['cnpj'], 'CD_FORNECEDOR' => null]);
                $this->evento('PORT007', (int) $nota->ID, 'entrada', $por, "NF {$n['numero']} {$n['fornecedor']}");
                $gravadas[] = $nota;
            }
            Cache::forget('portaria.fornecedores');

            return $gravadas;
        });
    }

    /** Saída do motorista: todas as notas da mesma entrada (mesmo RG e mesmo horário) que ainda estão na empresa. */
    public function saidaNotas(NotaFiscalPortaria $nota, Usuario $por): int
    {
        return DB::transaction(function () use ($nota, $por) {
            $notas = NotaFiscalPortaria::where('RG_MOTO', $nota->RG_MOTO)->where('DATA_IN', $nota->DATA_IN)->where('STATUS', 0)->lockForUpdate()->get();
            if ($notas->isEmpty()) {
                throw ValidationException::withMessages(['nota' => 'Estas notas já tiveram a saída registrada.']);
            }
            foreach ($notas as $n) {
                $n->update(['DATA_OUT' => now(), 'USER_ALT' => $por->id, 'STATUS' => 1]);
                $this->evento('PORT007', (int) $n->ID, 'saida', $por);
            }

            return $notas->count();
        });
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
