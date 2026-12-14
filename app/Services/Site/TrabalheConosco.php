<?php

namespace App\Services\Site;

use App\Models\Site\Curriculo;
use App\Models\Site\Destinatario;
use App\Models\Site\EventoSite;
use App\Models\Site\Oportunidade;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Página Trabalhe conosco do site e a gestão no portal (Webmaster › Trabalhe conosco) — regra ÚNICA: oportunidades
 * (vagas no ar no site), recebimento do currículo (PDF, DOC ou DOCX até 10 MB, conferido pelo CONTEÚDO do arquivo, não
 * só pela extensão; disco privado `curriculos/AAAA/MM/`) e a análise (situação, responsável, anotações).
 */
class TrabalheConosco
{
    public const SITUACOES = ['novo' => 'Novo', 'em_analise' => 'Em análise', 'selecionado' => 'Selecionado',
        'nao_selecionado' => 'Não selecionado', 'arquivado' => 'Arquivado'];

    public const SELOS = ['novo' => 'info', 'em_analise' => 'alerta', 'selecionado' => 'ok', 'nao_selecionado' => 'erro', 'arquivado' => 'neutro'];

    public const ARQUIVO_MAX_KB = 10240;

    /** extensão => tipos MIME aceitos (o conteúdo também é conferido pelos primeiros bytes). */
    public const TIPOS = [
        'pdf' => 'application/pdf',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    public const MENSAGEM_MAX = 1000;

    /** LGPD: o currículo é apagado de vez (arquivo, histórico e linha) depois destes dias (site:limpar-curriculos). */
    public const DIAS_LGPD = 90;

    /** Áreas sugeridas no banco de talentos (texto livre no banco; a lista só ajuda quem preenche). */
    public const AREAS = ['Administrativo', 'Comercial e vendas', 'Engenharia', 'Financeiro', 'Logística e expedição',
        'Manutenção', 'Marketing', 'Produção', 'Qualidade', 'Recursos humanos', 'Tecnologia da informação', 'Outra'];

    // ---------------------------------------------------------------- oportunidades

    /**
     * @param  array<string, mixed>  $dados
     * @param  list<int|string>  $usuarioIds
     */
    public function salvarOportunidade(?Oportunidade $o, array $dados, array $usuarioIds, ?string $emails): Oportunidade
    {
        return DB::transaction(function () use ($o, $dados, $usuarioIds, $emails) {
            $o ??= new Oportunidade;
            $antes = $o->situacao;
            $o->fill([
                'titulo' => trim($dados['titulo']),
                'area' => self::texto($dados['area'] ?? null),
                'local' => trim($dados['local']),
                'tipo_contratacao' => $dados['tipo_contratacao'],
                'modalidade' => $dados['modalidade'],
                'descricao' => trim(str_replace("\r\n", "\n", $dados['descricao'])),
                'requisitos' => self::texto($dados['requisitos'] ?? null, multilinha: true),
                'beneficios' => self::texto($dados['beneficios'] ?? null, multilinha: true),
                'situacao' => $dados['situacao'],
                'publicar_ate' => $dados['publicar_ate'] ?? null,
            ]);
            if ($o->situacao === 'publicada' && ($antes !== 'publicada' || $o->publicada_em === null)) {
                $o->publicada_em = now();
            }
            $o->save();
            app(DestinatariosSite::class)->definir(Destinatario::OPORTUNIDADE, (int) $o->id, $usuarioIds, $emails);
            SiteDinamico::esquecer();

            return $o;
        });
    }

    public function mudarSituacao(Oportunidade $o, string $situacao): void
    {
        if (! isset(Oportunidade::SITUACOES[$situacao])) {
            throw ValidationException::withMessages(['situacao' => 'Situação inválida.']);
        }
        $o->situacao = $situacao;
        if ($situacao === 'publicada') {
            $o->publicada_em = now();
            // Republicar uma vaga vencida: o prazo antigo sai (senão ela continuaria fora do site).
            if ($o->publicar_ate && $o->publicar_ate->toDateString() < Carbon::now(config('oee.fuso_exibicao'))->toDateString()) {
                $o->publicar_ate = null;
            }
        }
        $o->save();
        SiteDinamico::esquecer();
    }

    /** "Excluir": sai do site e da lista; nada é apagado (os currículos recebidos continuam com o nome da vaga). */
    public function excluirOportunidade(Oportunidade $o, Usuario $por): void
    {
        $o->forceFill(['situacao' => 'encerrada', 'excluido_em' => now(), 'excluido_por_id' => $por->id])->save();
        SiteDinamico::esquecer();
    }

    /** @return Collection<int, Oportunidade> */
    public function oportunidadesDoSite()
    {
        return Oportunidade::query()->noSite()->get();
    }

    // ---------------------------------------------------------------- recebimento (site)

    /**
     * Currículo que chegou pelo site. Lança ValidationException com mensagens em português, por campo.
     *
     * @param  array<string, mixed>  $d
     */
    public function receber(array $d, ?UploadedFile $arquivo, ?string $ip, ?string $navegador): Curriculo
    {
        $limpo = fn ($v, int $max) => mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags((string) $v)) ?? ''), 0, $max);
        $dados = [
            'nome' => $limpo($d['nome'] ?? '', 120),
            'email' => mb_strtolower($limpo($d['email'] ?? '', 150)),
            'telefone' => $limpo($d['telefone'] ?? '', 30),
            'cidade' => $limpo($d['cidade'] ?? '', 100),
            'area_interesse' => $limpo($d['area_interesse'] ?? '', 80),
            'linkedin' => $limpo($d['linkedin'] ?? '', 255),
            'mensagem' => mb_substr(trim(str_replace("\r\n", "\n", strip_tags((string) ($d['mensagem'] ?? '')))), 0, self::MENSAGEM_MAX + 1),
        ];
        $erros = [];
        if (mb_strlen($dados['nome']) < 3) {
            $erros['nome'] = 'Informe o seu nome completo.';
        }
        if (! filter_var($dados['email'], FILTER_VALIDATE_EMAIL)) {
            $erros['email'] = 'Informe um e-mail válido.';
        }
        if (strlen(preg_replace('/\D/', '', $dados['telefone'])) < 10) {
            $erros['telefone'] = 'Informe o telefone com DDD.';
        }
        if (mb_strlen($dados['cidade']) < 2) {
            $erros['cidade'] = 'Informe a cidade onde mora.';
        }
        if ($dados['linkedin'] !== '') {
            if (! preg_match('~^https?://~i', $dados['linkedin'])) {
                $dados['linkedin'] = 'https://'.$dados['linkedin'];
            }
            if (! filter_var($dados['linkedin'], FILTER_VALIDATE_URL)) {
                $erros['linkedin'] = 'Endereço inválido. Ex.: linkedin.com/in/seu-nome';
            }
        }
        if (mb_strlen($dados['mensagem']) > self::MENSAGEM_MAX) {
            $erros['mensagem'] = 'A apresentação pode ter até '.self::MENSAGEM_MAX.' caracteres.';
        }
        $vaga = null;
        $idVaga = (string) ($d['oportunidade_id'] ?? '');
        if ($idVaga !== '' && $idVaga !== '0') {
            $vaga = ctype_digit($idVaga) ? Oportunidade::query()->noSite()->find((int) $idVaga) : null;
            if ($vaga === null) {
                $erros['oportunidade_id'] = 'Esta vaga não está mais aberta. Escolha outra ou envie para o banco de talentos.';
            }
        }
        if ($erroArquivo = $this->conferirArquivo($arquivo)) {
            $erros['arquivo'] = $erroArquivo;
        }
        if (! filter_var($d['lgpd'] ?? false, FILTER_VALIDATE_BOOL)) {
            $erros['lgpd'] = 'Aceite o uso dos seus dados para o processo seletivo.';
        }
        if ($erros !== []) {
            throw ValidationException::withMessages($erros);
        }

        $ext = $this->extensao($arquivo);
        $caminho = $arquivo->storeAs('curriculos/'.now()->format('Y/m'), Str::uuid()->toString().'.'.$ext, 'local');
        $nomeOriginal = Str::slug(pathinfo($arquivo->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'curriculo';

        return Curriculo::create($dados + [
            'oportunidade_id' => $vaga?->id,
            'oportunidade_titulo' => $vaga?->titulo,
            'area_interesse' => $dados['area_interesse'] ?: null,
            'linkedin' => $dados['linkedin'] ?: null,
            'mensagem' => $dados['mensagem'] ?: null,
            'arquivo' => $caminho,
            'arquivo_nome' => mb_substr($nomeOriginal, 0, 140).'.'.$ext,
            'arquivo_tipo' => self::TIPOS[$ext],
            'arquivo_bytes' => (int) $arquivo->getSize(),
            'situacao' => 'novo',
            'ip' => $ip ? mb_substr($ip, 0, 45) : null,
            'navegador' => $navegador ? mb_substr($navegador, 0, 255) : null,
            'recebido_em' => now(),
        ]);
    }

    /** null = arquivo aceito. Confere tamanho, extensão e os primeiros bytes (PDF, Word 97-2003 e DOCX). */
    public function conferirArquivo(?UploadedFile $arquivo): ?string
    {
        if ($arquivo === null) {
            return 'Anexe o seu currículo (PDF, DOC ou DOCX).';
        }
        if (! $arquivo->isValid()) {
            return $arquivo->getError() === UPLOAD_ERR_INI_SIZE || $arquivo->getError() === UPLOAD_ERR_FORM_SIZE
                ? 'O arquivo passa de 10 MB.' : 'O arquivo não chegou inteiro. Tente de novo.';
        }
        if ($arquivo->getSize() > self::ARQUIVO_MAX_KB * 1024) {
            return 'O arquivo passa de 10 MB.';
        }
        if ($arquivo->getSize() < 100) {
            return 'O arquivo está vazio.';
        }
        $ext = $this->extensao($arquivo);
        if ($ext === null) {
            return 'Envie o currículo em PDF, DOC ou DOCX.';
        }
        $inicio = (string) file_get_contents($arquivo->getRealPath(), false, null, 0, 8);
        $ok = match ($ext) {
            'pdf' => str_starts_with($inicio, '%PDF-'),
            'doc' => str_starts_with($inicio, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1"),
            'docx' => str_starts_with($inicio, "PK\x03\x04") && $this->docxValido($arquivo->getRealPath()),
        };

        return $ok ? null : 'O arquivo não parece ser um '.strtoupper($ext).' válido.';
    }

    private function extensao(?UploadedFile $arquivo): ?string
    {
        $ext = mb_strtolower((string) $arquivo?->getClientOriginalExtension());

        return isset(self::TIPOS[$ext]) ? $ext : null;
    }

    /** DOCX = zip com word/document.xml (e sem macros: .docm não passa). */
    private function docxValido(string $caminho): bool
    {
        if (! class_exists(\ZipArchive::class)) {
            return true;
        }
        $zip = new \ZipArchive;
        if ($zip->open($caminho) !== true) {
            return false;
        }
        $ok = $zip->locateName('word/document.xml') !== false && $zip->locateName('word/vbaProject.bin') === false;
        $zip->close();

        return $ok;
    }

    // ---------------------------------------------------------------- gestão (portal)

    /** @param  array<string, mixed>  $f  situacao, vaga (id | "banco"), de, ate, busca */
    public function consulta(array $f): Builder
    {
        $fuso = config('oee.fuso_exibicao');
        $q = Curriculo::query()->with('responsavel');
        if (! empty($f['situacao']) && isset(self::SITUACOES[$f['situacao']])) {
            $q->where('situacao', $f['situacao']);
        } elseif (empty($f['situacao'])) {
            $q->where('situacao', '<>', 'arquivado');
        }
        if (($f['vaga'] ?? '') === 'banco') {
            $q->whereNull('oportunidade_id');
        } elseif (! empty($f['vaga']) && ctype_digit((string) $f['vaga'])) {
            $q->where('oportunidade_id', (int) $f['vaga']);
        }
        if (! empty($f['de']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['de'])) {
            $q->where('recebido_em', '>=', Carbon::parse($f['de'], $fuso)->startOfDay()->utc());
        }
        if (! empty($f['ate']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['ate'])) {
            $q->where('recebido_em', '<=', Carbon::parse($f['ate'], $fuso)->endOfDay()->utc());
        }
        if (! empty($f['busca'])) {
            $termo = '%'.mb_substr(trim((string) $f['busca']), 0, 100).'%';
            $q->where(fn ($w) => $w->where('nome', 'like', $termo)->orWhere('email', 'like', $termo)
                ->orWhere('cidade', 'like', $termo)->orWhere('area_interesse', 'like', $termo)->orWhere('telefone', 'like', $termo));
        }

        return $q->orderByDesc('recebido_em')->orderByDesc('id');
    }

    /** @return array<string, int> */
    public function contagens(): array
    {
        return Curriculo::query()->select('situacao', DB::raw('COUNT(*) AS total'))->groupBy('situacao')
            ->pluck('total', 'situacao')->map(fn ($n) => (int) $n)->all();
    }

    public function marcarLido(Curriculo $c): void
    {
        if ($c->lido_em === null) {
            $c->forceFill(['lido_em' => now()])->saveQuietly();
        }
    }

    public function atualizar(Curriculo $c, Usuario $por, string $situacao, ?int $responsavelId): bool
    {
        if (! isset(self::SITUACOES[$situacao])) {
            throw ValidationException::withMessages(['situacao' => 'Situação inválida.']);
        }
        if ($responsavelId !== null && ! Usuario::query()->whereKey($responsavelId)->where('ativo', true)->exists()) {
            throw ValidationException::withMessages(['responsavel_id' => 'Escolha um usuário ativo.']);
        }
        $mudou = false;
        DB::transaction(function () use ($c, $por, $situacao, $responsavelId, &$mudou) {
            if ($c->situacao !== $situacao) {
                $this->evento($c, $por, 'situacao', self::SITUACOES[$c->situacao].' → '.self::SITUACOES[$situacao]);
                $c->situacao = $situacao;
                $mudou = true;
            }
            if ((int) $c->responsavel_id !== (int) $responsavelId) {
                $nome = $responsavelId ? Usuario::find($responsavelId)?->nome : null;
                $this->evento($c, $por, 'responsavel', $nome ? 'Responsável: '.$nome : 'Sem responsável');
                $c->responsavel_id = $responsavelId;
                $mudou = true;
            }
            if ($mudou) {
                $c->atualizado_por_id = $por->id;
                $c->save();
            }
        });

        return $mudou;
    }

    public function anotar(Curriculo $c, Usuario $por, string $texto): void
    {
        $this->evento($c, $por, 'nota', mb_substr(trim($texto), 0, 2000));
    }

    public function evento(Curriculo $c, ?Usuario $por, string $tipo, ?string $texto): EventoSite
    {
        return EventoSite::create(['registro' => EventoSite::CURRICULO, 'registro_id' => $c->id, 'tipo' => $tipo,
            'texto' => $texto, 'usuario_id' => $por?->id]);
    }

    /** Dia (local) em que o currículo é apagado pela LGPD. */
    public static function apagarEm(Curriculo $c): Carbon
    {
        return $c->recebido_em->copy()->addDays(self::DIAS_LGPD)->timezone(config('oee.fuso_exibicao'));
    }

    /**
     * LGPD (aviso do site: "período máximo de 90 dias, depois a documentação é descartada"; decisão do usuário em
     * 14/12/2026): APAGA de vez os currículos recebidos há mais de DIAS_LGPD dias — o arquivo, o histórico e a linha.
     * Só pelo comando `site:limpar-curriculos` (agendador diário), nunca em migração. Devolve quantos apagou.
     */
    public function apagarVencidos(int $lote = 200): int
    {
        $limite = now()->subDays(self::DIAS_LGPD);
        $total = 0;
        do {
            $vencidos = Curriculo::query()->where('recebido_em', '<', $limite)->orderBy('id')->limit($lote)->get(['id', 'arquivo']);
            foreach ($vencidos as $c) {
                if ($c->arquivo !== '' && Storage::disk('local')->exists($c->arquivo)) {
                    Storage::disk('local')->delete($c->arquivo);
                }
            }
            $ids = $vencidos->pluck('id')->map(fn ($i) => (int) $i)->all();
            if ($ids !== []) {
                DB::transaction(function () use ($ids) {
                    EventoSite::query()->where('registro', EventoSite::CURRICULO)->whereIntegerInRaw('registro_id', $ids)->delete();
                    Curriculo::query()->whereIntegerInRaw('id', $ids)->delete();
                });
            }
            $total += count($ids);
        } while (count($ids) === $lote);

        return $total;
    }

    public function arquivoExiste(Curriculo $c): bool
    {
        return $c->arquivo !== '' && Storage::disk('local')->exists($c->arquivo);
    }

    private static function texto(?string $v, bool $multilinha = false): ?string
    {
        $v = trim(str_replace("\r\n", "\n", (string) $v));
        if (! $multilinha) {
            $v = preg_replace('/\s+/', ' ', $v) ?? '';
        }

        return $v === '' ? null : $v;
    }

    /** Tamanho legível: "2,4 MB". */
    public static function tamanho(int $bytes): string
    {
        return $bytes >= 1048576 ? number_format($bytes / 1048576, 1, ',', '.').' MB' : max(1, (int) round($bytes / 1024)).' KB';
    }
}
