@extends('emails.layout', ['topo' => config('oee.nome')])

@section('corpo')
<p style="margin:0 0 12px;font-size:18px;font-weight:600;">O envio de e-mail está funcionando.</p>
<p style="margin:0;">Este é o teste pedido por <strong>{{ $por }}</strong> em Segurança › SMTP, pelo servidor {{ $servidor }}.</p>
@endsection
