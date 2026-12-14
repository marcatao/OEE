{{-- Aviso quando o servidor de e-mail não está pronto: o que chega pelo site fica só no portal. --}}
@unless (app(\App\Services\Email\ServidorSmtp::class)->pronto())
  <p class="aviso alerta wm-aviso-smtp" role="status">
    @include('layouts.partials.icone', ['nome' => 'alerta'])
    <span>Os avisos por e-mail estão parados: o servidor de e-mail (SMTP) ainda não foi configurado. Tudo o que chega pelo
      site fica guardado aqui e sai por e-mail assim que ele for configurado
      @if (auth()->user()->podeSeguranca()) em <a href="{{ route('admin.smtp') }}">Segurança › SMTP</a>@else pelo Administrador de Tecnologia @endif.</span>
  </p>
@endunless
