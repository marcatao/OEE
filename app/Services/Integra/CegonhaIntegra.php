<?php

namespace App\Services\Integra;

use App\Models\Integra\Cegonha;
use App\Models\Integra\Postagem;
use App\Models\Usuario;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Integra › Cegonha (pedido do usuário em 21/12/2026: o antigo post "Cegonha" da Intranet, com a foto do filho
 * recém-nascido de um colaborador) — regra ÚNICA:
 * - é um TIPO de postagem do mesmo editor do Integra, para quem já publica (`integra_publicar`/`integra_moderar`);
 * - dados do bebê em `integra_cegonhas` (nome, nascimento, menino/menina) + o colaborador ligado ao login (pai ou
 *   mãe, setor); a foto é a primeira imagem do texto (botão "Imagem" do editor);
 * - o mural mostra o cartão animado `integra._cegonha` no lugar da galeria;
 * - o colaborador recebe no sino as curtidas e os comentários da postagem, como o autor (MuralIntegra::homenageadoEm).
 * Scoped: o mapa das postagens é lido uma vez por requisição.
 */
class CegonhaIntegra
{
    public const ASSUNTO = 'Cegonha';

    public const SEXOS = ['menino' => 'Menino', 'menina' => 'Menina'];

    public const PARENTESCOS = ['pai' => 'Pai', 'mae' => 'Mãe'];

    public const NOME_MAX = 80;

    /** @var array<int, int>|null ID_POST => id da cegonha */
    private ?array $mapa = null;

    /** @var array<int, Cegonha|null> */
    private array $cegonhas = [];

    /** @var array<int, list<int>> */
    private array $homenageado = [];

    /** Cegonha da postagem (com o colaborador), ou null se a postagem é comum. */
    public function daPostagem(int $idPost): ?Cegonha
    {
        $this->mapa ??= Cegonha::query()->pluck('id', 'id_post')->mapWithKeys(fn ($id, $post) => [(int) $post => (int) $id])->all();
        $id = $this->mapa[$idPost] ?? null;

        return $id ? ($this->cegonhas[$id] ??= Cegonha::query()->with('usuario')->find($id)) : null;
    }

    /** Regras dos campos do editor (rascunho: tudo opcional; o que falta para publicar vai em pendencias()). */
    public function regras(): array
    {
        return [
            'tipo' => ['nullable', 'in:comum,cegonha'],
            'cegonha_nome' => ['nullable', 'string', 'max:'.self::NOME_MAX],
            'cegonha_nascimento' => ['nullable', 'date_format:Y-m-d'],
            'cegonha_sexo' => ['nullable', Rule::in(array_keys(self::SEXOS))],
            'cegonha_usuario' => ['nullable', 'integer'],
            'cegonha_parentesco' => ['nullable', Rule::in(array_keys(self::PARENTESCOS))],
            'cegonha_setor' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * Dados da cegonha vindos do editor (já validados por regras()). Postagem comum = null.
     *
     * @return array{nome_bebe: ?string, nascimento: ?string, sexo: string, usuario_id: ?int, parentesco: string, setor: ?string}|null
     */
    public function doEditor(array $d): ?array
    {
        if (($d['tipo'] ?? 'comum') !== 'cegonha') {
            return null;
        }
        $nascimento = $d['cegonha_nascimento'] ?? null;
        if ($nascimento && $nascimento > now(config('oee.fuso_exibicao'))->toDateString()) {
            throw ValidationException::withMessages(['cegonha_nascimento' => 'A data de nascimento não pode ser no futuro.']);
        }
        $usuarioId = (int) ($d['cegonha_usuario'] ?? 0) ?: null;
        if ($usuarioId && ! Usuario::query()->whereKey($usuarioId)->where('ativo', true)->exists()) {
            throw ValidationException::withMessages(['cegonha_usuario' => 'Escolha um colaborador ativo.']);
        }
        $nome = trim((string) ($d['cegonha_nome'] ?? ''));
        $setor = trim((string) ($d['cegonha_setor'] ?? ''));

        return [
            'nome_bebe' => $nome !== '' ? $nome : null,
            'nascimento' => $nascimento ?: null,
            'sexo' => $d['cegonha_sexo'] ?? 'menino',
            'usuario_id' => $usuarioId,
            'parentesco' => $d['cegonha_parentesco'] ?? 'pai',
            'setor' => $setor !== '' ? $setor : null,
        ];
    }

    /** Grava (ou tira, se a postagem voltou a ser comum) os dados da cegonha da postagem. Chamado dentro do salvar. */
    public function gravar(Postagem $p, ?array $dados): void
    {
        $atual = Cegonha::query()->where('id_post', $p->ID_POST)->first();
        if ($dados === null) {
            $atual?->delete();
        } else {
            if (! $dados['setor'] && $dados['usuario_id']) {
                $u = Usuario::query()->find($dados['usuario_id']);
                $dados['setor'] = trim((string) ($u?->setor ?: $u?->departamento)) ?: null;
            }
            $atual ? $atual->fill($dados)->save() : Cegonha::create(['id_post' => $p->ID_POST] + $dados);
        }
        $this->mapa = null;
        $this->cegonhas = [];
        $this->homenageado = [];
    }

    /** O que falta numa postagem Cegonha para publicar. @return array<string, string> */
    public function pendencias(Postagem $p): array
    {
        $c = Cegonha::query()->where('id_post', $p->ID_POST)->first();
        if (! $c) {
            return [];
        }
        $erros = [];
        if (! $c->nome_bebe) {
            $erros['cegonha_nome'] = 'Cegonha: escreva o nome do bebê.';
        }
        if (! $c->nascimento) {
            $erros['cegonha_nascimento'] = 'Cegonha: informe a data de nascimento.';
        }
        if (! $c->usuario_id) {
            $erros['cegonha_usuario'] = 'Cegonha: escolha o colaborador (pai ou mãe).';
        }
        if (! str_contains((string) $p->MENSAGEM, '<img')) {
            $erros['cegonha_foto'] = 'Cegonha: inclua a foto do bebê pelo botão "Imagem".';
        }

        return $erros;
    }

    /** Título da postagem quando quem publica não escreve um: "Bem-vindo, Joaquim!". */
    public function tituloPadrao(array $dados): ?string
    {
        return $dados['nome_bebe'] ? ($dados['sexo'] === 'menina' ? 'Bem-vinda, ' : 'Bem-vindo, ').$dados['nome_bebe'].'!' : null;
    }

    /** Cegonha montada sem gravar (pré-visualização do editor). */
    public function previa(?array $dados): ?Cegonha
    {
        if ($dados === null) {
            return null;
        }
        $c = new Cegonha($dados);
        if ($dados['usuario_id']) {
            $c->setRelation('usuario', Usuario::query()->find($dados['usuario_id']));
            if (! $c->setor) {
                $c->setor = trim((string) ($c->usuario?->setor ?: $c->usuario?->departamento)) ?: null;
            }
        }

        return $c;
    }

    /** Data de nascimento por extenso curto para o cartão (07/10/2025). */
    public function nascimento(Cegonha $c): ?string
    {
        return $c->nascimento ? Carbon::parse($c->nascimento)->format('d/m/Y') : null;
    }

    /**
     * Postagens Cegonha em que o usuário é o colaborador ligado: ele acompanha as curtidas e os comentários delas como
     * se fosse o autor (pedido do usuário em 21/12/2026).
     *
     * @return list<int>
     */
    public function postagensDe(Usuario $u): array
    {
        return $this->homenageado[(int) $u->id] ??= Cegonha::query()->where('usuario_id', $u->id)->pluck('id_post')
            ->map(fn ($i) => (int) $i)->values()->all();
    }
}
