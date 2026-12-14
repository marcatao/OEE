@php($novosCurriculos = \App\Models\Site\Curriculo::query()->where('situacao', 'novo')->count())
@include('webmaster._topo', [
    'titulo' => 'Trabalhe conosco',
    'texto' => 'Currículos enviados pela página Trabalhe conosco do site e as oportunidades (vagas) que aparecem nela.',
    'icone' => 'maleta',
    'site' => rtrim(config('site.url'), '/').'/trabalhe-conosco/',
    'acao' => request()->routeIs('webmaster.trabalhe.oportunidades') ? ['rota' => 'webmaster.trabalhe.oportunidades.create', 'rotulo' => 'Nova oportunidade'] : null,
    'abas' => [
        ['rota' => 'webmaster.trabalhe.curriculos', 'rotulo' => 'Currículos recebidos', 'ativo' => request()->routeIs('webmaster.trabalhe.curriculos*'), 'numero' => $novosCurriculos ?: null],
        ['rota' => 'webmaster.trabalhe.oportunidades', 'rotulo' => 'Oportunidades', 'ativo' => request()->routeIs('webmaster.trabalhe.oportunidades*')],
    ],
])
