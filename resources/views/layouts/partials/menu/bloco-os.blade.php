{{-- Blocos ORDENS DE SERVIÇO, MANUTENÇÃO, FERRAMENTARIA e TECNOLOGIA (18/12/2026): itens pela regra única
     App\Support\MenuOrdensServico (mesmas páginas e permissões; nos blocos de unidade a página abre filtrada), separados
     em submódulos por tipo de página desde 21/12/2026 (MenuOrdensServico::submodulos). Parâmetro: $bloco. --}}
@include('layouts.partials.menu.submodulos', ['bloco' => $bloco, 'titulo' => \App\Support\MenuOrdensServico::BLOCOS[$bloco]['titulo'],
  'submodulos' => \App\Support\MenuOrdensServico::submodulos($u, $bloco)])
