{{-- Local (sala, banheiro…, Ordens de serviço › Locais) de uma SS/OS: código, nome, tipo, edificação e andar; o código
     abre o cadastro para os administradores. Variável: $local. --}}
@if (auth()->user()?->ehAdmin())<a href="{{ route('os.cadastros.locais.edit', $local->id) }}"><code>{{ $local->codigo }}</code></a>@else<code>{{ $local->codigo }}</code>@endif {{ $local->nome }}@if ($local->tipo || $local->edificacao || $local->andar) <small class="suave">· {{ implode(' · ', array_filter([$local->tipo, $local->edificacao?->nome, $local->andar])) }}</small>@endif
