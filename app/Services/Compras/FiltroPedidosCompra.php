<?php

namespace App\Services\Compras;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Filtro da tela Compras › Pedidos de compra: período de EMISSÃO (vale para encerrados e rejeitados; os em aberto
 * entram sempre), cartão escolhido e busca. Padrão: últimos 90 dias, cartão "Pendentes".
 */
final class FiltroPedidosCompra
{
    public const DIAS_PADRAO = 90;

    public function __construct(
        public CarbonImmutable $de,
        public CarbonImmutable $ate,
        public string $cartao = 'pendentes',
        public string $busca = '',
    ) {}

    public static function padrao(): self
    {
        $hoje = CarbonImmutable::now(PainelPedidosCompra::fuso())->startOfDay();

        return new self($hoje->subDays(self::DIAS_PADRAO), $hoje);
    }

    public static function daRequisicao(Request $request): self
    {
        $f = self::padrao();
        $data = function ($valor) {
            return is_string($valor) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)
                ? CarbonImmutable::createFromFormat('!Y-m-d', $valor, PainelPedidosCompra::fuso()) : null;
        };
        $f->de = $data($request->query('de')) ?: $f->de;
        $f->ate = $data($request->query('ate')) ?: $f->ate;
        if ($f->de->gt($f->ate)) {
            [$f->de, $f->ate] = [$f->ate, $f->de];
        }
        $cartao = (string) $request->query('cartao', '');
        $f->cartao = array_key_exists($cartao, PainelPedidosCompra::CARTOES) ? $cartao : 'pendentes';
        $f->busca = mb_substr(trim((string) $request->query('busca', '')), 0, 60);

        return $f;
    }

    /** Cópia com alguns campos trocados. */
    public function com(array $campos): self
    {
        $novo = clone $this;
        foreach ($campos as $campo => $valor) {
            $novo->{$campo} = $valor;
        }

        return $novo;
    }

    /** Parâmetros da URL (para links e paginação); null retira. */
    public function parametros(array $trocar = []): array
    {
        return array_filter(array_merge([
            'de' => $this->de->format('Y-m-d'),
            'ate' => $this->ate->format('Y-m-d'),
            'cartao' => $this->cartao === 'pendentes' ? null : $this->cartao,
            'busca' => $this->busca !== '' ? $this->busca : null,
        ], $trocar), fn ($v) => $v !== null && $v !== '');
    }
}
