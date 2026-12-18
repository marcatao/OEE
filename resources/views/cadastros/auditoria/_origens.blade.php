{{-- De onde vem o acesso a UMA página (resultado de App\Support\RegraPermissao::avaliar em $r). Quando não abre:
     - concedida de propósito (grupo, liberação direta, perfil que cita a página) = origens riscadas em vermelho + motivo;
     - só pelo "todas as páginas" num módulo que exige perfil próprio = cinza, "exige o perfil …" (esperado, 18/12/2026). --}}
@php
  $motivo = \App\Support\RegraPermissao::textoBloqueio($r['bloqueio'], $r['perfil_exigido']);
  $semEfeito = \App\Services\Seguranca\AuditoriaAcessos::semEfeito($r);
  $foraDoAlcance = \App\Services\Seguranca\AuditoriaAcessos::foraDoAlcance($r);
@endphp
@foreach ($r['origens'] as $o)
  @if ($r['pode'] || $o['tipo'] === 'todos')
    <span class="aud-origem {{ $o['tipo'] }}">{{ $o['texto'] }}</span>
  @elseif (empty($o['amplo']))
    <span class="aud-origem sem-efeito" title="Não abre: {{ $motivo }}"><s>{{ $o['texto'] }}</s></span>
  @endif
@endforeach
@if ($semEfeito && $motivo)<span class="aud-origem sem-efeito">não abre: {{ $motivo }}</span>@endif
@if ($foraDoAlcance && $motivo)<span class="aud-origem todos" title="O &quot;todas as páginas&quot; do perfil não cobre os módulos que exigem perfil próprio: é o esperado.">{{ ucfirst($motivo) }}</span>@endif
@if (($restrita ?? false) && $r['pode'])<span class="aud-origem restrita">Restrita</span>@endif
