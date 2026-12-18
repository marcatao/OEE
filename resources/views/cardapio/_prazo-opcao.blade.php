{{-- Prazo para pedir de uma opção de prato (17/12/2026): premium (só sexta, pedido até quinta) e o horário limite.
     "Prato premium" fica sempre à mostra; o horário fica RECOLHIDO (o RH quase não muda: abre em "Alterar horário").
     Marcar "Premium" desliga os dias da semana do mesmo formulário e troca o horário padrão ([data-premium], componentes.js 13). --}}
@php
  $premium = (bool) ($opcao?->premium ?? false);
  $hora = $opcao ? $opcao->horaLimite() : \App\Models\Cardapio\OpcaoLight::HORA_PADRAO;
  $sufixo = $opcao ? $opcao->id : 'nova';
  $textoDia = $premium ? \App\Models\Cardapio\OpcaoLight::TEXTO_DIA_PREMIUM : \App\Models\Cardapio\OpcaoLight::TEXTO_DIA_NORMAL;
  // Horário do premium no texto (18/12/2026): o desta opção, se já é premium; senão o padrão que ela ganharia.
  $horaPremium = $premium ? $hora : \App\Models\Cardapio\OpcaoLight::HORA_PREMIUM;
@endphp
<fieldset class="cardapio-prazo">
  <legend>Prazo para pedir</legend>
  <label class="cardapio-prazo-premium">
    <input type="checkbox" name="premium" value="1" @checked($premium) data-premium
           data-hora-padrao="{{ \App\Models\Cardapio\OpcaoLight::HORA_PADRAO }}" data-hora-premium="{{ \App\Models\Cardapio\OpcaoLight::HORA_PREMIUM }}"
           data-texto-normal="{{ \App\Models\Cardapio\OpcaoLight::TEXTO_DIA_NORMAL }}" data-texto-premium="{{ \App\Models\Cardapio\OpcaoLight::TEXTO_DIA_PREMIUM }}">
    <span><strong>Prato premium</strong> — servido só na sexta-feira. O pedido deve ser feito até as
      <strong data-prazo-premium>{{ $horaPremium }}</strong> da quinta-feira que antecede o prato.</span>
  </label>
  <details class="cardapio-prazo-detalhe" @if ($errors->has('hora_limite')) open @endif>
    <summary>Pedido até as <strong data-prazo-resumo>{{ $hora }}</strong> <span data-prazo-texto>{{ $textoDia }}</span>
      <span class="cardapio-prazo-alterar">· Alterar horário</span></summary>
    <label class="cardapio-prazo-hora" for="hora-{{ $sufixo }}">
      Pedir até as
      <input type="time" id="hora-{{ $sufixo }}" name="hora_limite" value="{{ $hora }}" required data-rotulo="Horário limite" data-hora-limite>
      <span class="suave" data-prazo-texto>{{ $textoDia }}</span>
    </label>
  </details>
  <input type="hidden" name="prazo_enviado" value="1">
</fieldset>
