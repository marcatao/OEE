{{-- Layout dos e-mails do portal (ServidorSmtp). E-mail não lê o CSS do portal: os estilos ficam no próprio HTML, com as
     mesmas cores da identidade (verde Alumbra). --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $assuntoEmail ?? config('oee.nome') }}</title>
</head>
<body style="margin:0;padding:0;background:#f2f5f3;font-family:Segoe UI,Arial,sans-serif;color:#16231c;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f2f5f3;padding:24px 12px;">
  <tr><td align="center">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:620px;background:#ffffff;border:1px solid #dde6e0;border-radius:12px;">
      <tr><td style="background:#007a49;border-radius:12px 12px 0 0;padding:18px 28px;color:#ffffff;font-size:15px;font-weight:600;letter-spacing:.02em;">
        {{ $topo ?? 'Alumbra' }}
      </td></tr>
      <tr><td style="padding:28px;font-size:15px;line-height:1.55;">
        @yield('corpo')
      </td></tr>
      <tr><td style="padding:16px 28px;border-top:1px solid #dde6e0;color:#5b6b62;font-size:12px;">
        @yield('rodape', 'Mensagem automática de '.config('oee.nome').'.')
      </td></tr>
    </table>
  </td></tr>
</table>
</body>
</html>
