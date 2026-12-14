<?php

namespace App\Services\Site;

use App\Models\Site\Destinatario;
use App\Models\Usuario;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Quem recebe por e-mail o que chega pelo site (regra única): usuários do portal e/ou e-mails digitados, por assunto do
 * contato, por oportunidade e para o banco de talentos (currículos sem vaga). Trocar a lista não mexe no que já chegou.
 */
class DestinatariosSite
{
    public const MAX_EMAILS = 20;

    /** @return Collection<int, Destinatario> */
    public function de(string $origem, ?int $origemId): Collection
    {
        return Destinatario::query()->with('usuario')->where('origem', $origem)
            ->when($origemId === null, fn ($q) => $q->whereNull('origem_id'), fn ($q) => $q->where('origem_id', $origemId))
            ->orderBy('id')->get();
    }

    /** @return list<string> e-mails que recebem (sem repetir; usuários inativos ou sem e-mail ficam de fora) */
    public function enderecos(string $origem, ?int $origemId): array
    {
        return $this->de($origem, $origemId)->map->enderecoEfetivo()->filter()->unique()->values()->all();
    }

    /** @return list<string> e-mails digitados (texto livre: vírgula, ponto e vírgula, espaço ou quebra de linha) */
    public static function separarEmails(?string $texto): array
    {
        $lista = preg_split('/[\s,;]+/', mb_strtolower(trim((string) $texto))) ?: [];

        return array_values(array_unique(array_filter($lista, fn ($e) => $e !== '')));
    }

    /**
     * Troca a lista. $campo = nome do campo do formulário para o erro.
     *
     * @param  list<int|string>  $usuarioIds
     */
    public function definir(string $origem, ?int $origemId, array $usuarioIds, ?string $emailsTexto, string $campo = 'emails'): void
    {
        $emails = self::separarEmails($emailsTexto);
        $invalidos = array_filter($emails, fn ($e) => ! filter_var($e, FILTER_VALIDATE_EMAIL) || mb_strlen($e) > 150);
        if ($invalidos !== []) {
            throw ValidationException::withMessages([$campo => 'E-mail inválido: '.implode(', ', $invalidos).'.']);
        }
        if (count($emails) > self::MAX_EMAILS) {
            throw ValidationException::withMessages([$campo => 'No máximo '.self::MAX_EMAILS.' e-mails digitados.']);
        }
        $ids = Usuario::query()->whereIntegerInRaw('id', array_map('intval', $usuarioIds))->pluck('id')->map(fn ($i) => (int) $i)->all();

        DB::transaction(function () use ($origem, $origemId, $ids, $emails) {
            Destinatario::query()->where('origem', $origem)
                ->when($origemId === null, fn ($q) => $q->whereNull('origem_id'), fn ($q) => $q->where('origem_id', $origemId))
                ->delete();
            foreach ($ids as $id) {
                Destinatario::create(['origem' => $origem, 'origem_id' => $origemId, 'usuario_id' => $id]);
            }
            foreach ($emails as $e) {
                Destinatario::create(['origem' => $origem, 'origem_id' => $origemId, 'email' => $e]);
            }
        });
    }

    /** Texto curto para listas: "Ana, Beto e rh@alumbra.com.br". */
    public function resumo(Collection $destinatarios): string
    {
        $nomes = $destinatarios->map(fn (Destinatario $d) => $d->usuario_id ? ($d->usuario?->nome ?? '—') : $d->email)->filter()->values();
        if ($nomes->isEmpty()) {
            return '';
        }

        return $nomes->count() === 1 ? $nomes[0] : $nomes->slice(0, -1)->join(', ').' e '.$nomes->last();
    }

    /** @return list<array{valor: int, nome: string, detalhe: string, marcado: bool, usuario: Usuario}> itens da escolha-multipla */
    public function itensUsuarios(Collection $destinatarios): array
    {
        $marcados = $destinatarios->pluck('usuario_id')->filter()->map(fn ($i) => (int) $i)->all();

        return Usuario::query()->where('ativo', true)->whereNotNull('email')->orderBy('nome')->get()
            ->map(fn (Usuario $u) => ['valor' => $u->id, 'nome' => $u->nome, 'detalhe' => $u->email,
                'marcado' => in_array((int) $u->id, $marcados, true), 'usuario' => $u])->all();
    }

    public function emailsDigitados(Collection $destinatarios): string
    {
        return $destinatarios->pluck('email')->filter()->join("\n");
    }
}
