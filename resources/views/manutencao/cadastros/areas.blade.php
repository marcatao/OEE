@extends('layouts.portal')

@section('titulo', 'Áreas executantes')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Ordens de serviço › Cadastros</p>
  <h1>Áreas executantes</h1>
  <p class="suave">Quem executa o serviço (ex.: Elétrica, Mecânica, Ferramentaria, TI). A unidade da área decide se a SS vai para a
    Manutenção, a Tecnologia ou a Ferramentaria. As <strong>metas</strong> (horas:minutos) aparecem no painel: atendimento = da abertura do
    chamado ao 1º apontamento de horas; reparo = do 1º apontamento à conclusão da OS. Na <strong>Manutenção</strong>, passou da meta o
    Gestor de Manutenção é avisado e, passado o tempo de <strong>Escalar diretor</strong> depois desse aviso, o Diretor Industrial (vazio = não
    escala para o diretor; área sem meta = sem escalonamento).</p>
  @include('partials.filtro-unidade')
  @include('manutencao._erros')
  <div class="rolagem">
  <table class="tabela tabela-form">
    <thead><tr><th>Unidade</th><th>Código</th><th>Nome</th><th>Meta atendimento</th><th>Meta reparo</th><th>Escalar diretor — atendimento (+hh:mm)</th><th>Escalar diretor — reparo (+hh:mm)</th><th>Situação</th><th></th></tr></thead>
    <tbody>
    @foreach ($areas as $a)
      <tr>
        <td>@include('partials.campo-unidade', ['registro' => $a, 'semRotulo' => true, 'form' => 'area-'.$a->id])</td>
        <td><input form="area-{{ $a->id }}" name="codigo" required maxlength="20" value="{{ $a->codigo }}" aria-label="Código" size="8"></td>
        <td><input form="area-{{ $a->id }}" name="nome" required maxlength="80" value="{{ $a->nome }}" aria-label="Nome"></td>
        <td><input form="area-{{ $a->id }}" name="meta_atendimento" maxlength="8" size="6" placeholder="hh:mm" pattern="\d{1,4}(:[0-5]\d)?" value="{{ \App\Models\Manutencao\AreaExecutante::hhmm($a->meta_atendimento_min) }}" aria-label="Meta de atendimento (horas:minutos)"></td>
        <td><input form="area-{{ $a->id }}" name="meta_reparo" maxlength="8" size="6" placeholder="hh:mm" pattern="\d{1,4}(:[0-5]\d)?" value="{{ \App\Models\Manutencao\AreaExecutante::hhmm($a->meta_reparo_min) }}" aria-label="Meta de reparo (horas:minutos)"></td>
        @php($escala = in_array($a->unidade, ['manutencao', 'ambos'], true))
        <td><input form="area-{{ $a->id }}" name="escalar_diretor_atendimento" maxlength="8" size="6" placeholder="{{ $escala ? 'hh:mm' : '—' }}" pattern="\d{1,4}(:[0-5]\d)?" value="{{ \App\Models\Manutencao\AreaExecutante::hhmm($a->escalar_diretor_atendimento_min) }}" @disabled(! $escala) title="{{ $escala ? 'Depois do aviso ao Gestor de Manutenção' : 'Escalonamento só na unidade Manutenção' }}" aria-label="Escalar ao diretor — atendimento (horas:minutos depois do aviso ao gestor)"></td>
        <td><input form="area-{{ $a->id }}" name="escalar_diretor_reparo" maxlength="8" size="6" placeholder="{{ $escala ? 'hh:mm' : '—' }}" pattern="\d{1,4}(:[0-5]\d)?" value="{{ \App\Models\Manutencao\AreaExecutante::hhmm($a->escalar_diretor_reparo_min) }}" @disabled(! $escala) title="{{ $escala ? 'Depois do aviso ao Gestor de Manutenção' : 'Escalonamento só na unidade Manutenção' }}" aria-label="Escalar ao diretor — reparo (horas:minutos depois do aviso ao gestor)"></td>
        <td><select form="area-{{ $a->id }}" name="ativo" aria-label="Situação"><option value="1" @selected($a->ativo)>Ativa</option><option value="0" @selected(! $a->ativo)>Inativa</option></select></td>
        <td><form id="area-{{ $a->id }}" method="post" action="{{ route('os.cadastros.areas.update', ['area' => $a] + array_filter(['unidade' => $unidade])) }}">@csrf @method('put')<button class="botao pequeno" type="submit">Salvar</button></form></td>
      </tr>
    @endforeach
      <tr>
        <td>@include('partials.campo-unidade', ['registro' => $nova, 'semRotulo' => true, 'form' => 'area-nova'])</td>
        <td><input form="area-nova" name="codigo" required maxlength="20" placeholder="Código" aria-label="Código" size="8"></td>
        <td><input form="area-nova" name="nome" required maxlength="80" placeholder="Nova área" aria-label="Nome"></td>
        <td><input form="area-nova" name="meta_atendimento" maxlength="8" size="6" placeholder="hh:mm" pattern="\d{1,4}(:[0-5]\d)?" aria-label="Meta de atendimento (horas:minutos)"></td>
        <td><input form="area-nova" name="meta_reparo" maxlength="8" size="6" placeholder="hh:mm" pattern="\d{1,4}(:[0-5]\d)?" aria-label="Meta de reparo (horas:minutos)"></td>
        <td><input form="area-nova" name="escalar_diretor_atendimento" maxlength="8" size="6" placeholder="hh:mm" pattern="\d{1,4}(:[0-5]\d)?" title="Só na unidade Manutenção" aria-label="Escalar ao diretor — atendimento (horas:minutos depois do aviso ao gestor)"></td>
        <td><input form="area-nova" name="escalar_diretor_reparo" maxlength="8" size="6" placeholder="hh:mm" pattern="\d{1,4}(:[0-5]\d)?" title="Só na unidade Manutenção" aria-label="Escalar ao diretor — reparo (horas:minutos depois do aviso ao gestor)"></td>
        <td><input form="area-nova" type="hidden" name="ativo" value="1">Ativa</td>
        <td><form id="area-nova" method="post" action="{{ route('os.cadastros.areas.store', array_filter(['unidade' => $unidade])) }}">@csrf<button class="botao pequeno" type="submit">Incluir</button></form></td>
      </tr>
    </tbody>
  </table>
  </div>
</section>
@endsection
