{{-- Tabela "rótulo: valor" dos e-mails. $campos = ['Rótulo' => 'valor'] (vazios ficam de fora). --}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:16px 0;">
  @foreach ($campos as $rotulo => $valor)
    @continue($valor === null || $valor === '')
    <tr>
      <td style="padding:8px 12px 8px 0;border-bottom:1px solid #eef2ef;color:#5b6b62;font-size:13px;width:34%;vertical-align:top;">{{ $rotulo }}</td>
      <td style="padding:8px 0;border-bottom:1px solid #eef2ef;font-size:14px;vertical-align:top;">{{ $valor }}</td>
    </tr>
  @endforeach
</table>
