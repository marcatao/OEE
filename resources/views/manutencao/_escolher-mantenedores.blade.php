{{-- Escolha de vários mantenedores com busca. Variáveis: $mantenedores, $marcados (ids), $fixo (mantenedor logado: sempre
     marcado), $area (nome da área executante), $todosMarcados (opcional: "Selecionar todos" já marcado — Ferramentaria) e
     $titulo (opcional: título no lugar de "Mantenedores da área …"; tela da OS, 21/12/2026). --}}
@include('partials.escolha-multipla', [
  'nome' => 'mantenedores[]',
  'titulo' => $titulo ?? 'Mantenedores'.(! empty($area) ? ' da área '.$area : ''),
  'vazio' => 'Definir depois',
  'busca' => 'Buscar mantenedor por nome ou área…',
  'semItens' => 'Nenhum mantenedor cadastrado nesta área executante.',
  'todos' => isset($todosMarcados) ? (bool) $todosMarcados : null,
  'itens' => $mantenedores->map(fn ($mt) => [
    'valor' => $mt->id,
    'nome' => $mt->nomeExibicao(),
    'detalhe' => $mt->areas->isNotEmpty() ? 'Áreas: '.$mt->areas->pluck('nome')->join(', ') : 'Sem áreas cadastradas',
    'marcado' => ! empty($todosMarcados) || in_array($mt->id, $marcados ?? [], true),
    'fixo' => isset($fixo) && $fixo?->id === $mt->id,
    'usuario' => $mt->usuario,
  ])->all(),
])
