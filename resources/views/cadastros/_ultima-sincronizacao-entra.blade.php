{{-- Última sincronização com o Entra ID (Segurança › Sincronização Entra ID, 18/12/2026), nas telas Usuários e Grupos.
     Variáveis: $ultimaEntra (ExecucaoSincronizacaoEntra|null) e $proximaEntra (Carbon|null). --}}
<p class="entra-sinc-linha {{ $ultimaEntra?->situacao === 'erro' ? 'texto-alerta' : 'suave' }}" role="status">
  @include('layouts.partials.icone', ['nome' => 'atualizar'])
  <span>
    <strong>Última sincronização com o Entra ID:</strong>
    @if ($ultimaEntra)
      @dataHora($ultimaEntra->terminado_em ?? $ultimaEntra->iniciado_em)
      ({{ \App\Models\Entra\ExecucaoSincronizacaoEntra::SITUACOES[$ultimaEntra->situacao] ?? $ultimaEntra->situacao }}{{ $ultimaEntra->origem === 'manual' ? ', pedida por '.($ultimaEntra->solicitadoPor?->nome ?? '—') : ', agendada' }})
    @else
      ainda não rodou pela agenda
    @endif
    · <strong>Próxima:</strong> @if ($proximaEntra) @dataHora($proximaEntra) @else agenda desligada @endif
    · <a href="{{ route('admin.entra') }}">Agenda e histórico</a>
  </span>
</p>
