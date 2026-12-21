{{-- Bloco do menu com submódulos por tipo de página (21/12/2026); quais páginas e em que submódulo: App\Support\MenuSubmodulos
     (cada link com a mesma permissão de antes). --}}
@include('layouts.partials.menu.submodulos', ['bloco' => 'portaria', 'titulo' => \App\Support\MenuSubmodulos::BLOCOS['portaria'],
  'submodulos' => \App\Support\MenuSubmodulos::submodulos($u, 'portaria')])
