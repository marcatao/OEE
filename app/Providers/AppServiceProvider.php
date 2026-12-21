<?php

namespace App\Providers;

use App\Services\Assistente\ClienteClaude;
use App\Services\Assistente\ClienteClaudeAnthropic;
use App\Services\Biblioteca\PostagensLivro;
use App\Services\Integra\CegonhaIntegra;
use App\Services\Menu\FavoritosMenu;
use App\Services\MetaProducao;
use App\Services\Portaria\NomesFornecedores;
use App\Services\PrevisaoTerminoOp;
use App\Services\RecursosHumanos\Aniversariantes;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use SocialiteProviders\Azure\AzureExtendSocialite;
use SocialiteProviders\Manager\SocialiteWasCalled;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // "Pergunte para Alumbra": cliente da API da Claude (os testes trocam por um falso).
        $this->app->singleton(ClienteClaude::class, ClienteClaudeAnthropic::class);
        // Meta de produção (pç/min): guarda a meta de cada OP durante a requisição (Timeline, painéis, app).
        $this->app->scoped(MetaProducao::class);
        $this->app->scoped(PrevisaoTerminoOp::class); // memória da previsão por requisição
        $this->app->scoped(FavoritosMenu::class); // favoritos do menu lidos uma vez por requisição
        $this->app->scoped(NomesFornecedores::class); // nome atual do fornecedor das notas, lido uma vez por requisição
        $this->app->scoped(PostagensLivro::class); // postagens "Livro novo" lidas uma vez por requisição
        $this->app->scoped(Aniversariantes::class); // postagens de aniversário lidas uma vez por requisição
        $this->app->scoped(CegonhaIntegra::class); // postagens Cegonha lidas uma vez por requisição
    }

    public function boot(): void
    {
        self::aplicarEnderecoPublico();

        // Provedor "azure" do Socialite (Microsoft Entra ID).
        Event::listen(SocialiteWasCalled::class, [AzureExtendSocialite::class, 'handle']);

        // Formulários do site público (Webmaster): limite por IP, sem sessão. Resposta em JSON para o JS do site.
        $limite = fn (int $vezes, int $minutos, string $texto) => fn (Request $r) => Limit::perMinutes($minutos, $vezes)->by($r->ip())
            ->response(fn () => response()->json(['mensagem' => $texto, 'itens' => [$texto]], 429, ['Cache-Control' => 'no-store']));
        RateLimiter::for('site-token', $limite(30, 1, 'Muitas tentativas. Aguarde um minuto.'));
        RateLimiter::for('site-contato', $limite(5, 10, 'Muitas mensagens em pouco tempo. Aguarde alguns minutos ou fale pelo SAC.'));
        RateLimiter::for('site-curriculo', $limite(4, 10, 'Muitos envios em pouco tempo. Aguarde alguns minutos e tente de novo.'));

        // @dataHora($valor): data gravada em UTC exibida no fuso local (dd/mm/aaaa HH:mm).
        Blade::directive('dataHora', fn ($expr) => "<?php echo e(\\App\\Providers\\AppServiceProvider::dataHora($expr)); ?>");
    }

    /**
     * Endereço público (APP_URL=https://www.alumbra.com.br; o portal fica em /oee pelas rotas): todos os links,
     * redirecionamentos e o retorno do login usam esse endereço, mesmo quando o servidor recebe a requisição por um
     * proxy ou por outro nome. Vale para APP_URL em HTTPS (produção) ou com subpasta; em desenvolvimento
     * (http://localhost...) nada muda: o Laravel usa o endereço da própria requisição.
     */
    public static function aplicarEnderecoPublico(): void
    {
        $url = rtrim((string) config('app.url'), '/');
        // APP_URL antigo (".../oee", do tempo da subpasta do IIS): o /oee agora vem das rotas; sem tirar daqui, os
        // links sairiam "/oee/oee/...".
        $url = (string) preg_replace('~/oee$~i', '', $url);
        $temSubpasta = trim((string) parse_url($url, PHP_URL_PATH), '/') !== '';
        if (! str_starts_with($url, 'https://') && ! $temSubpasta) {
            return;
        }

        URL::forceRootUrl($url);
        if (str_starts_with($url, 'https://')) {
            URL::forceScheme('https');
        }
    }

    public static function dataHora($valor): string
    {
        if (! $valor) {
            return '-';
        }

        return Carbon::parse($valor, 'UTC')->setTimezone(config('oee.fuso_exibicao'))->format('d/m/Y H:i');
    }
}
