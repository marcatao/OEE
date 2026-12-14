@extends('emails.layout', ['topo' => 'Contato pelo site — '.$contato->rotuloAssunto()])

@section('corpo')
<p style="margin:0 0 4px;font-size:18px;font-weight:600;">Nova mensagem pelo site</p>
<p style="margin:0;color:#5b6b62;">{{ $contato->numero() }} · recebida em {{ $recebido }}</p>
@include('emails._campos', ['campos' => [
    'Objetivo do contato' => $contato->rotuloAssunto(),
    'Nome' => $contato->nome,
    'E-mail' => $contato->email,
    'Telefone' => $contato->telefone,
    'Cidade ou região' => $contato->cidade,
]])
<p style="margin:0 0 6px;color:#5b6b62;font-size:13px;">Mensagem</p>
<div style="background:#f2f5f3;border-radius:8px;padding:14px 16px;white-space:pre-line;">{{ $contato->mensagem }}</div>
<p style="margin:22px 0 0;">Para responder, use "Responder" do seu e-mail (vai direto para {{ $contato->email }}) ou registre o
  atendimento no portal:</p>
<p style="margin:14px 0 0;"><a href="{{ $link }}" style="display:inline-block;background:#007a49;color:#ffffff;text-decoration:none;font-weight:600;padding:10px 18px;border-radius:8px;">Abrir no portal</a></p>
@endsection

@section('rodape')
Você recebe este e-mail porque está entre os destinatários do assunto "{{ $contato->rotuloAssunto() }}" (Webmaster › Contato).
@endsection
