{{-- 2ª aprovação da SS da Ferramentaria (Gestor da Ferramentaria; pedido do usuário em 17/12/2026): passo "Etapas" — para
     cada componente da 1ª aprovação, as etapas ATIVAS de que ele participa (uma ou mais; o roteiro segue a ordem do
     cadastro). Ao aprovar vira OS e cada componente começa na 1ª etapa marcada. Variáveis: $ferr (itens, etapas). --}}
<fieldset class="ss-etapa ferr-aprovacao" id="ferr-etapas">
  <legend><span class="ss-passo">E</span> Etapas</legend>
  <p class="suave ss-ajuda">Marque de quais etapas cada componente participa. O roteiro segue a ordem do cadastro das etapas.</p>
  @if ($ferr['etapas']->isEmpty())
    <p class="aviso erro">Nenhuma etapa ativa (Ferramentaria › Etapas).</p>
  @else
  <div class="rolagem" tabindex="0" role="region" aria-label="Etapas de cada componente">
  <table class="tabela ferr-matriz">
    <thead><tr><th>Componente</th>@foreach ($ferr['etapas'] as $e)<th>{{ $e->nome }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach ($ferr['itens'] as $item)
      @php($marcadas = array_map('intval', (array) old('etapas.'.$item->id, [])))
      <tr>
        <td class="ferr-matriz-comp">
          @if ($item->imagem_caminho)<img src="{{ route('ferramentaria.componentes.imagem', $item->id) }}" alt="" class="ferr-miniatura" loading="lazy">@endif
          <span><strong>{{ $item->nome() }}</strong><br><small class="suave">{{ $item->componente?->codigo }} · prioridade {{ $item->prioridade }} · {{ $item->quantidade }} peça(s)</small></span>
        </td>
        @foreach ($ferr['etapas'] as $e)
          <td class="centro"><input type="checkbox" name="etapas[{{ $item->id }}][]" value="{{ $e->id }}" aria-label="{{ $item->nome() }}: {{ $e->nome }}" @checked(in_array((int) $e->id, $marcadas, true))></td>
        @endforeach
      </tr>
    @endforeach
    </tbody>
  </table>
  </div>
  @error('etapas')<p class="erro">{{ $message }}</p>@enderror
  @foreach ($ferr['itens'] as $item)@error('etapas.'.$item->id)<p class="erro">{{ $message }}</p>@enderror @endforeach
  @endif
</fieldset>
