@php($novosContato = \App\Models\Site\ContatoSite::query()->where('situacao', 'novo')->count())
@include('webmaster._topo', [
    'titulo' => 'Contato',
    'texto' => 'Mensagens enviadas pelo formulário de contato do site e os assuntos do campo "Qual é o objetivo do contato?", cada um com quem recebe o aviso por e-mail.',
    'icone' => 'mensagem',
    'site' => rtrim(config('site.url'), '/').'/contato/',
    'abas' => [
        ['rota' => 'webmaster.contato.mensagens', 'rotulo' => 'Mensagens recebidas', 'ativo' => request()->routeIs('webmaster.contato.mensagens*'), 'numero' => $novosContato ?: null],
        ['rota' => 'webmaster.contato.assuntos', 'rotulo' => 'Assuntos e destinatários', 'ativo' => request()->routeIs('webmaster.contato.assuntos*')],
    ],
])
