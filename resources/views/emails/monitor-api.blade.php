@extends('emails.layout', ['topo' => config('oee.nome')])

@section('corpo')
<p style="margin:0 0 12px;font-size:18px;font-weight:600;">{{ $titulo }}</p>
@foreach ($linhas as $linha)
  <p style="margin:0 0 6px;">{!! preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', e($linha)) !!}</p>
@endforeach
@if ($link)
  <p style="margin:16px 0 0;"><a href="{{ $link }}">Abrir no Monitoramento de APIs</a></p>
@endif
@endsection
