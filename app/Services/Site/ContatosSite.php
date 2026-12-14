<?php

namespace App\Services\Site;

use App\Models\Site\AssuntoContato;
use App\Models\Site\ContatoSite;
use App\Models\Site\Destinatario;
use App\Models\Site\EventoSite;
use App\Models\Usuario;
use App\Services\Email\ServidorSmtp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Formulário de contato do site e a gestão no portal (Webmaster › Contato) — regra ÚNICA: assuntos (o que o site
 * mostra no "Qual é o objetivo do contato?"), recebimento da mensagem, situação/responsável/anotações e a resposta por
 * e-mail. O aviso aos destinatários do assunto sai pelo `site:enviar-avisos` (AvisosSite), nunca durante o envio do
 * site (o SMTP lento não trava quem está no site).
 */
class ContatosSite
{
    public const SITUACOES = ['novo' => 'Novo', 'em_atendimento' => 'Em atendimento', 'respondido' => 'Respondido', 'arquivado' => 'Arquivado'];

    /** Cor da etiqueta de cada situação (classes do portal.css). */
    public const SELOS = ['novo' => 'info', 'em_atendimento' => 'alerta', 'respondido' => 'ok', 'arquivado' => 'neutro'];

    public const MENSAGEM_MAX = 4000;

    public const RESPOSTA_MAX = 5000;

    public function __construct(private readonly ServidorSmtp $smtp) {}

    // ---------------------------------------------------------------- assuntos

    /** @return list<array{id: int, label: string}> o que o site mostra (mesmo formato do contactSubjects do site) */
    public function assuntosDoSite(): array
    {
        return AssuntoContato::query()->noSite()->get(['id', 'nome'])
            ->map(fn ($a) => ['id' => (int) $a->id, 'label' => $a->nome])->all();
    }

    /** @param  array{nome: string, descricao?: ?string, ordem?: ?int, ativo?: bool}  $dados */
    public function salvarAssunto(?AssuntoContato $assunto, array $dados, array $usuarioIds, ?string $emails): AssuntoContato
    {
        $nome = trim(preg_replace('/\s+/', ' ', $dados['nome']) ?? '');
        $repetido = AssuntoContato::query()->naoExcluidos()->whereRaw('LOWER(nome) = ?', [mb_strtolower($nome)])
            ->when($assunto?->exists, fn ($q) => $q->where('id', '<>', $assunto->id))->exists();
        if ($repetido) {
            throw ValidationException::withMessages(['nome' => 'Já existe um assunto com esse nome.']);
        }

        return DB::transaction(function () use ($assunto, $dados, $nome, $usuarioIds, $emails) {
            $assunto ??= new AssuntoContato;
            $assunto->fill([
                'nome' => $nome,
                'descricao' => isset($dados['descricao']) && trim((string) $dados['descricao']) !== '' ? trim($dados['descricao']) : null,
                'ordem' => $dados['ordem'] ?? ($assunto->exists ? $assunto->ordem : ((int) AssuntoContato::max('ordem')) + 10),
                'ativo' => (bool) ($dados['ativo'] ?? true),
            ])->save();
            app(DestinatariosSite::class)->definir(Destinatario::ASSUNTO, (int) $assunto->id, $usuarioIds, $emails);
            SiteDinamico::esquecer();

            return $assunto;
        });
    }

    public function alternarAssunto(AssuntoContato $assunto): void
    {
        $assunto->update(['ativo' => ! $assunto->ativo]);
        SiteDinamico::esquecer();
    }

    /** "Excluir": sai do site e da lista do portal; nada é apagado (os contatos recebidos continuam com o nome). */
    public function excluirAssunto(AssuntoContato $assunto, Usuario $por): void
    {
        $assunto->forceFill(['ativo' => false, 'excluido_em' => now(), 'excluido_por_id' => $por->id])->save();
        SiteDinamico::esquecer();
    }

    /** Nova ordem (lista de ids na ordem da tela). */
    public function ordenarAssuntos(array $ids): void
    {
        DB::transaction(function () use ($ids) {
            foreach (array_values($ids) as $i => $id) {
                AssuntoContato::query()->whereKey((int) $id)->update(['ordem' => ($i + 1) * 10]);
            }
        });
        SiteDinamico::esquecer();
    }

    // ---------------------------------------------------------------- recebimento (site)

    /**
     * Mensagem que chegou pelo site (POST /contato/enviar) — regra única da base de leads `site_contatos`. Lança
     * ValidationException com mensagens em português, por campo (nome do campo no formulário do site).
     *
     * @param  array<string, mixed>  $d  perfil, nome, email, telefone, cidade, assunto_id (ou assunto = texto), mensagem, lgpd, pagina
     */
    public function receber(array $d, ?string $ip, ?string $navegador): ContatoSite
    {
        $limpo = fn ($v, int $max) => mb_substr(trim(preg_replace('/[ \t]+/', ' ', strip_tags((string) $v)) ?? ''), 0, $max);
        $dados = [
            'perfil' => (string) ($d['perfil'] ?? ''),
            'nome' => $limpo($d['nome'] ?? '', 120),
            'email' => mb_strtolower($limpo($d['email'] ?? '', 150)),
            'telefone' => $limpo($d['telefone'] ?? '', 30),
            'cidade' => $limpo($d['cidade'] ?? '', 120),
            'mensagem' => trim(str_replace("\r\n", "\n", strip_tags((string) ($d['mensagem'] ?? '')))),
        ];
        $erros = [];
        if (! isset(ContatoSite::PERFIS[$dados['perfil']])) {
            $erros['perfil'] = 'Escolha o seu perfil.';
        }
        if (mb_strlen($dados['nome']) < 2) {
            $erros['nome'] = 'Informe o seu nome.';
        }
        if (! filter_var($dados['email'], FILTER_VALIDATE_EMAIL)) {
            $erros['email'] = 'Informe um e-mail válido.';
        }
        if ($dados['telefone'] !== '' && strlen(preg_replace('/\D/', '', $dados['telefone'])) < 8) {
            $erros['telefone'] = 'Telefone incompleto.';
        }
        if ($dados['cidade'] === '') {
            $erros['cidade'] = 'Informe a cidade ou região.';
        }
        // Assunto pelo id da lista do portal; sem id (js antigo em cache), pelo texto escolhido.
        $assunto = ctype_digit((string) ($d['assunto_id'] ?? ''))
            ? AssuntoContato::query()->noSite()->find((int) $d['assunto_id'])
            : (trim((string) ($d['assunto'] ?? '')) !== ''
                ? AssuntoContato::query()->noSite()->whereRaw('LOWER(nome) = ?', [mb_strtolower(trim((string) $d['assunto']))])->first()
                : null);
        if ($assunto === null) {
            $erros['objetivo'] = 'Escolha o objetivo do contato.';
        }
        if (mb_strlen($dados['mensagem']) < 5) {
            $erros['msg'] = 'Escreva a mensagem.';
        } elseif (mb_strlen($dados['mensagem']) > self::MENSAGEM_MAX) {
            $erros['msg'] = 'A mensagem pode ter até 4.000 caracteres.';
        }
        if (! filter_var($d['lgpd'] ?? false, FILTER_VALIDATE_BOOL)) {
            $erros['lgpd'] = 'Aceite a política de privacidade.';
        }
        if ($erros !== []) {
            throw ValidationException::withMessages($erros);
        }
        // Só o caminho do próprio site (nunca um endereço de fora).
        $pagina = mb_substr((string) ($d['pagina'] ?? ''), 0, 255);

        return ContatoSite::create($dados + [
            'assunto_id' => $assunto->id,
            'assunto' => mb_substr($assunto->nome, 0, 120),
            'telefone' => $dados['telefone'] ?: null,
            'pagina' => preg_match('~^/[^\s]*$~', $pagina) ? $pagina : null,
            'situacao' => 'novo',
            'ip' => $ip ? mb_substr($ip, 0, 45) : null,
            'navegador' => $navegador ? mb_substr($navegador, 0, 255) : null,
        ]);
    }

    // ---------------------------------------------------------------- gestão (portal)

    /** @param  array<string, mixed>  $f  situacao, assunto, responsavel (id | "eu" | "sem"), de, ate (Y-m-d locais), busca */
    public function consulta(array $f, Usuario $eu): Builder
    {
        $fuso = config('oee.fuso_exibicao');
        $q = ContatoSite::query()->with(['responsavel']);
        if (! empty($f['situacao']) && isset(self::SITUACOES[$f['situacao']])) {
            $q->where('situacao', $f['situacao']);
        } elseif (empty($f['situacao'])) {
            $q->where('situacao', '<>', 'arquivado');
        }
        if (! empty($f['assunto']) && ctype_digit((string) $f['assunto'])) {
            $q->where('assunto_id', (int) $f['assunto']);
        }
        if (! empty($f['perfil']) && isset(ContatoSite::PERFIS[$f['perfil']])) {
            $q->where('perfil', $f['perfil']);
        }
        if (($f['responsavel'] ?? '') === 'eu') {
            $q->where('responsavel_id', $eu->id);
        } elseif (($f['responsavel'] ?? '') === 'sem') {
            $q->whereNull('responsavel_id');
        }
        if (! empty($f['de']) && $de = self::data($f['de'])) {
            $q->where('criado_em', '>=', Carbon::parse($de, $fuso)->startOfDay()->utc());
        }
        if (! empty($f['ate']) && $ate = self::data($f['ate'])) {
            $q->where('criado_em', '<=', Carbon::parse($ate, $fuso)->endOfDay()->utc());
        }
        if (! empty($f['busca'])) {
            $termo = '%'.mb_substr(trim((string) $f['busca']), 0, 100).'%';
            $q->where(fn ($w) => $w->where('nome', 'like', $termo)->orWhere('email', 'like', $termo)
                ->orWhere('mensagem', 'like', $termo)->orWhere('cidade', 'like', $termo)->orWhere('telefone', 'like', $termo));
        }

        return $q->orderByDesc('criado_em')->orderByDesc('id');
    }

    /** @return array<string, int> quantos em cada situação (todos os assuntos) */
    public function contagens(): array
    {
        return ContatoSite::query()->select('situacao', DB::raw('COUNT(*) AS total'))->groupBy('situacao')
            ->pluck('total', 'situacao')->map(fn ($n) => (int) $n)->all();
    }

    public function marcarLido(ContatoSite $c): void
    {
        if ($c->lido_em === null) {
            $c->forceFill(['lido_em' => now()])->saveQuietly();
        }
    }

    /** Situação e responsável (cada mudança vai para o histórico). Devolve se algo mudou. */
    public function atualizar(ContatoSite $c, Usuario $por, string $situacao, ?int $responsavelId): bool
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

    public function anotar(ContatoSite $c, Usuario $por, string $texto): void
    {
        $this->evento($c, $por, 'nota', mb_substr(trim($texto), 0, 2000));
    }

    /**
     * Responde por e-mail para quem escreveu (resposta = e-mail de quem responde). Grava no histórico, assume o contato se
     * estava sem responsável e passa para "Respondido". Lança RuntimeException se o e-mail não sair (nada muda).
     */
    public function responder(ContatoSite $c, Usuario $por, string $texto): void
    {
        $texto = trim($texto);
        if (mb_strlen($texto) < 2) {
            throw ValidationException::withMessages(['resposta' => 'Escreva a resposta.']);
        }
        $this->smtp->enviar($c->email, 'Re: '.$c->rotuloAssunto().' — Alumbra', 'emails.site-resposta',
            ['contato' => $c, 'texto' => mb_substr($texto, 0, self::RESPOSTA_MAX), 'por' => $por], $por->email ?: null);

        DB::transaction(function () use ($c, $por, $texto) {
            $this->evento($c, $por, 'resposta', mb_substr($texto, 0, self::RESPOSTA_MAX));
            if ($c->situacao !== 'respondido') {
                $this->evento($c, $por, 'situacao', self::SITUACOES[$c->situacao].' → '.self::SITUACOES['respondido']);
            }
            $c->forceFill(['situacao' => 'respondido', 'responsavel_id' => $c->responsavel_id ?? $por->id,
                'atualizado_por_id' => $por->id])->save();
        });
    }

    public function evento(ContatoSite $c, ?Usuario $por, string $tipo, ?string $texto): EventoSite
    {
        return EventoSite::create(['registro' => EventoSite::CONTATO, 'registro_id' => $c->id, 'tipo' => $tipo,
            'texto' => $texto, 'usuario_id' => $por?->id]);
    }

    /** "Ana, Beto e rh@…" de cada assunto (para a lista do portal). */
    public function avisoPendente(ContatoSite $c): ?string
    {
        if ($c->aviso_enviado_em) {
            return null;
        }

        return $c->aviso_erro ?: 'Aviso por e-mail na fila (sai em até 1 minuto).';
    }

    private static function data(string $v): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
    }

    public static function resumoMensagem(string $texto, int $max = 140): string
    {
        return Str::limit(preg_replace('/\s+/', ' ', $texto) ?? '', $max);
    }

    /** Sem RuntimeException solta: mensagem para a tela. */
    public static function falhaEnvio(RuntimeException $e): string
    {
        return 'O e-mail não foi enviado: '.$e->getMessage();
    }
}
