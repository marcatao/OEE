{{-- Célula "Revisão" da lista: situação da revisão periódica dos acessos ($r = AuditoriaAcessos linha['revisao']). --}}
@php [$rotulo, $cor] = \App\Services\Seguranca\AuditoriaAcessos::SITUACOES_REVISAO[$r['situacao']]; @endphp
<td style="white-space:nowrap">
  @if ($r['situacao'] === 'nao_se_aplica')
    <span class="suave">—</span>
  @else
    <span class="aud-al {{ $cor }}">{{ $rotulo }}</span>
    @if ($r['ultima'])<br><small class="suave">@dataHora($r['ultima']->revisado_em)</small>@endif
  @endif
</td>
