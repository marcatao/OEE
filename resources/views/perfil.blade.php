@extends('layouts.portal')

@section('titulo', 'Meu perfil')

@section('conteudo')
<section class="cartao">
  <div class="perfil-cabecalho">
    @include('partials.avatar', ['usuario' => $u, 'classe' => 'grande'])
    <div>
      <h1>{{ $u->nome ?? $u->email }}</h1>
      <p class="suave">{{ collect([$u->cargo, $u->setor])->filter()->join(' · ') ?: 'Cargo e setor não informados' }}</p>
      @php
        // Perfis agrupados por área (pedido do usuário em 10/12/2026: tela mais limpa e legível). O nome da área sai do
        // rótulo do perfil ("Mantenedor de Produção" → área Manutenção, papel "Mantenedor").
        $areasPerfil = ['operador' => 'Manutenção', '_manutencao' => 'Manutenção', '_producao' => 'Manutenção', '_tecnologia' => 'Tecnologia', '_ferramentaria' => 'Ferramentaria'];
        $doGrupo = $u->perfisDosGrupos();
        $proprios = $u->perfisProprios();
        $porArea = array_fill_keys(['Manutenção', 'Tecnologia', 'Ferramentaria', 'Outros módulos'], []);
        foreach ($u->perfisAcesso() as $chave) {
          $rotulo = \App\Models\Usuario::perfisDisponiveis()[$chave]['rotulo'] ?? $chave;
          $area = collect($areasPerfil)->first(fn ($nome, $sufixo) => $chave === $sufixo || str_ends_with($chave, $sufixo)) ?? 'Outros módulos';
          $papel = trim(preg_replace('/\s+de\s+(Manutenção|Produção|Tecnologia|Ferramentaria)$/u', '', $rotulo));
          $porArea[$area][] = ['nome' => $papel, 'grupo' => in_array($chave, $doGrupo, true) && ! in_array($chave, $proprios, true)];
        }
        $porArea = array_filter($porArea);
        $gruposEntra = $u->grupos->filter(fn ($g) => $g->doEntra())->sortBy('nome');
        $gruposLocais = $u->grupos->reject(fn ($g) => $g->doEntra())->sortBy('nome');
      @endphp
      @if ($porArea === [])
        <p><span class="etiqueta perfil-sem_acesso">Sem perfil de acesso</span></p>
      @else
        <dl class="perfil-acessos" aria-label="Perfis de acesso">
          @foreach ($porArea as $area => $papeis)
            <div>
              <dt>{{ $area }}</dt>
              <dd>@foreach ($papeis as $p)<span class="etiqueta perfil-papel" @if ($p['grupo']) title="Pelo grupo" @endif>{{ $p['nome'] }}@if ($p['grupo'])<small> · pelo grupo</small>@endif</span>@endforeach</dd>
            </div>
          @endforeach
        </dl>
      @endif
      @if ($u->grupos->isNotEmpty())
        <details class="perfil-grupos">
          <summary>Grupos <span class="suave">({{ $u->grupos->count() }})</span></summary>
          @foreach ([['Do Entra ID', $gruposEntra], ['Do portal', $gruposLocais]] as [$titulo, $lista])
            @continue($lista->isEmpty())
            <p class="perfil-grupos-titulo suave">{{ $titulo }}</p>
            <div class="perfil-grupos-lista">@foreach ($lista as $g)<span @class(['etiqueta', 'perfil-grupo-inativo' => ! $g->ativo]) @unless ($g->ativo) title="Grupo inativo" @endunless>{{ $g->nome }}</span>@endforeach</div>
          @endforeach
        </details>
      @endif
      @if (rescue(fn () => \App\Services\InventarioTi\TermosResponsabilidade::temEquipamentos($u), false, false))
        <p><a class="botao secundario pequeno" href="{{ route('inventario-ti.meus') }}">@include('layouts.partials.icone', ['nome' => 'celular']) Meus equipamentos</a></p>
      @endif
    </div>
    <span class="topo-espaco"></span>
    <form method="post" action="{{ route('perfil.entra') }}">
      @csrf
      <button class="botao secundario" type="submit" @disabled(! $podeLerEntra)
              title="{{ $podeLerEntra ? 'Troca setor, cargo, e-mail, celular e foto pelos dados do Microsoft Entra ID' : 'Saia e entre novamente para liberar esta opção' }}">
        @include('layouts.partials.icone', ['nome' => 'atualizar']) Atualizar com o Entra ID
      </button>
    </form>
  </div>

  @if ($errors->any())<p class="aviso erro" role="alert" style="margin-top:1rem">{{ $errors->first() }}</p>@endif

  <form method="post" action="{{ route('perfil.update') }}" enctype="multipart/form-data">
    @csrf
    @method('put')

    <h2>Dados profissionais</h2>
    <div class="campos">
      <label>Setor
        <input name="setor" maxlength="120" value="{{ old('setor', $u->setor) }}" placeholder="Ex.: Produção">
      </label>
      <label>Cargo
        <input name="cargo" maxlength="120" value="{{ old('cargo', $u->cargo) }}" placeholder="Ex.: Supervisor de produção">
      </label>
      <label>E-mail de contato
        <input name="email_contato" type="email" maxlength="320" value="{{ old('email_contato', $u->email_contato ?? $u->email) }}">
      </label>
      <label>Celular
        <input name="celular" type="tel" maxlength="40" value="{{ old('celular', $u->celular) }}" placeholder="(11) 99999-9999">
      </label>
    </div>

    <h2>Foto de perfil</h2>
    {{-- Recorte da foto (pedido do usuário em 16/12/2026): escolhida a imagem, abre o quadro para mover, aproximar e
         girar (public/oee/js/recorte-foto.js); o recorte vai no lugar do arquivo e o formulário é salvo. A foto vai
         também para o Microsoft 365 (Entra ID), e a trocada lá chega aqui sozinha (usuarios:sincronizar-fotos). --}}
    <div class="foto-campos" data-recorte-foto>
      <div class="foto-linha">
        @include('partials.avatar', ['usuario' => $u, 'classe' => 'grande'])
        <div class="foto-botoes">
          <label class="botao secundario">
            @include('layouts.partials.icone', ['nome' => 'camera']) Escolher foto
            <input type="file" name="foto" accept="image/jpeg,image/png,image/webp" class="visualmente-oculto" data-recorte-arquivo aria-label="Escolher foto">
          </label>
          @if ($u->temFoto())
            <button type="button" class="botao secundario" data-recorte-atual="{{ $u->urlFoto() }}">Ajustar a foto atual</button>
          @endif
        </div>
      </div>
      <small class="suave">JPG, PNG ou WEBP. Depois de escolher, você ajusta o enquadramento. A foto também é trocada no
        Microsoft 365 (Teams, Outlook) e, se você trocar lá, ela aparece aqui sozinha em até meia hora.</small>
      @if ($u->temFoto())
        <label class="opcao"><input type="checkbox" name="remover_foto" value="1"> <span>Remover a foto atual</span></label>
      @endif
    </div>

    <dialog class="dialogo recorte-dialogo" data-recorte-dialogo aria-labelledby="recorte-titulo">
      <h2 id="recorte-titulo">Ajustar a foto</h2>
      <p class="suave recorte-dica">Arraste para mover. Use o controle (ou a rodinha do mouse) para aproximar.</p>
      <div class="recorte-area" data-recorte-area tabindex="0" role="application"
           aria-label="Área do recorte: setas movem, + e − aproximam e afastam">
        <canvas data-recorte-canvas></canvas>
        <span class="recorte-mascara" aria-hidden="true"></span>
      </div>
      <div class="recorte-controles">
        <button type="button" class="botao secundario pequeno" data-recorte-zoom="-1" aria-label="Afastar">−</button>
        <input type="range" min="1" max="4" step="0.01" value="1" data-recorte-zoom-faixa aria-label="Aproximar">
        <button type="button" class="botao secundario pequeno" data-recorte-zoom="1" aria-label="Aproximar">+</button>
        <button type="button" class="botao secundario pequeno" data-recorte-girar>@include('layouts.partials.icone', ['nome' => 'atualizar']) Girar</button>
        <button type="button" class="botao secundario pequeno" data-recorte-centralizar>Centralizar</button>
      </div>
      <p class="aviso erro" data-recorte-erro hidden></p>
      <div class="acoes">
        <button type="button" class="botao" data-recorte-usar>@include('layouts.partials.icone', ['nome' => 'check']) Salvar foto</button>
        <button type="button" class="botao secundario" data-recorte-cancelar>Cancelar</button>
      </div>
    </dialog>

    <h2>Identificação <small class="suave">(somente leitura)</small></h2>
    <div class="campos">
      <label>ID no portal
        <input value="{{ $u->id }}" readonly>
      </label>
      <label>Matrícula
        <input value="{{ $u->matricula ?? 'Não cadastrada no Entra ID' }}" readonly>
      </label>
      <label>Conta Microsoft (login)
        <input value="{{ $u->email }}" readonly>
      </label>
      <label><span>Centro de custo <small>(local de escritório no Entra ID)</small></span>
        <input value="{{ $u->local_escritorio ?? 'Não informado no Entra ID' }}" readonly>
      </label>
      <label>Departamento
        <input value="{{ $u->departamento ?? 'Não informado no Entra ID' }}" readonly>
      </label>
      <label>Gerente responsável
        <input value="{{ $u->gerente_nome ? $u->gerente_nome.($u->gerente_email ? ' ('.$u->gerente_email.')' : '') : 'Não informado no Entra ID' }}" readonly>
      </label>
      <label>ID do objeto no Entra ID
        <input value="{{ $u->entra_oid }}" readonly>
      </label>
      <label>Último login
        <input value="@dataHora($u->ultimo_login_em)" readonly>
      </label>
      <label>Dados lidos do Entra ID em
        <input value="{{ $u->perfil_entra_em ? \App\Providers\AppServiceProvider::dataHora($u->perfil_entra_em) : 'Ainda não lidos' }}" readonly>
      </label>
    </div>

    <div class="acoes" style="margin-top:1.5rem">
      <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'check']) Salvar perfil</button>
      <a class="botao secundario" href="{{ route('inicio') }}">Cancelar</a>
      {{-- Tour de boas-vindas (12/12/2026): abre de novo no Integra, onde estão o menu e o atalho do cardápio. --}}
      <a class="botao secundario" href="{{ route('integra.index', ['tour' => 1]) }}">Ver o tour de novo</a>
    </div>
  </form>
</section>
<script src="{{ asset('oee/js/recorte-foto.js') }}?v={{ @filemtime(public_path('oee/js/recorte-foto.js')) }}" defer></script>
@endsection
