@extends('emails.layout', ['topo' => 'Alumbra'])

@section('corpo')
<p style="margin:0 0 14px;">Olá, {{ $contato->nome }}.</p>
<div style="white-space:pre-line;">{{ $texto }}</div>
<p style="margin:22px 0 0;">Atenciosamente,<br><strong>{{ $por->nome }}</strong>@if ($por->cargo)<br><span style="color:#5b6b62;">{{ $por->cargo }}</span>@endif<br>Alumbra</p>
<div style="margin-top:26px;padding-top:14px;border-top:1px solid #eef2ef;color:#5b6b62;font-size:13px;">
  <p style="margin:0 0 6px;">Sua mensagem ({{ $contato->numero() }}, {{ $contato->rotuloAssunto() }}):</p>
  <div style="white-space:pre-line;">{{ \Illuminate\Support\Str::limit($contato->mensagem, 1500) }}</div>
</div>
@endsection

@section('rodape')
Alumbra Produtos Elétricos e Eletrônicos Ltda. · www.alumbra.com.br
@endsection
