@extends('emails.layout', ['topo' => 'Trabalhe conosco — '.$curriculo->vaga()])

@section('corpo')
<p style="margin:0 0 4px;font-size:18px;font-weight:600;">Novo currículo pelo site</p>
<p style="margin:0;color:#5b6b62;">{{ $curriculo->numero() }} · recebido em {{ $recebido }}</p>
@include('emails._campos', ['campos' => [
    'Vaga' => $curriculo->vaga(),
    'Área de interesse' => $curriculo->area_interesse,
    'Nome' => $curriculo->nome,
    'E-mail' => $curriculo->email,
    'Telefone' => $curriculo->telefone,
    'Cidade' => $curriculo->cidade,
    'LinkedIn' => $curriculo->linkedin,
]])
@if ($curriculo->mensagem)
  <p style="margin:0 0 6px;color:#5b6b62;font-size:13px;">Apresentação</p>
  <div style="background:#f2f5f3;border-radius:8px;padding:14px 16px;white-space:pre-line;">{{ $curriculo->mensagem }}</div>
@endif
<p style="margin:22px 0 0;">{{ $anexado ? 'O currículo segue em anexo.' : 'O arquivo é grande demais para o e-mail: baixe-o no portal.' }}</p>
<p style="margin:14px 0 0;"><a href="{{ $link }}" style="display:inline-block;background:#007a49;color:#ffffff;text-decoration:none;font-weight:600;padding:10px 18px;border-radius:8px;">Abrir no portal</a></p>
@endsection

@section('rodape')
Dados pessoais (LGPD): use só para o processo seletivo. Você recebe este e-mail por estar entre os destinatários de
"{{ $curriculo->vaga() }}" (Webmaster › Trabalhe conosco).
@endsection
