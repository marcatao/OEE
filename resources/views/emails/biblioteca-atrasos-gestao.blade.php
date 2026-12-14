@extends('emails.layout', ['topo' => config('biblioteca.nome')])

@section('corpo')
<p style="margin:0 0 12px;font-size:18px;font-weight:600;">Livros com devolução atrasada</p>
<p style="margin:0 0 12px;">Olá, {{ $nome }}. Estes {{ $atrasados->count() }} {{ $atrasados->count() === 1 ? 'livro está' : 'livros estão' }} com a devolução atrasada:</p>
<table cellpadding="6" cellspacing="0" style="border-collapse:collapse;width:100%;font-size:14px;">
  <tr style="background:#e4f3eb;text-align:left;"><th>Nº</th><th>Livro</th><th>Leitor</th><th>Devia voltar</th><th>Atraso</th></tr>
  @foreach ($atrasados as $e)
    <tr style="border-bottom:1px solid #dde6e0;">
      <td>{{ $e->livro->codigoFormatado() }}</td><td>{{ $e->livro->titulo }}</td><td>{{ $e->nomeLeitor() }}</td>
      <td>{{ $e->devolucao_prevista->format('d/m/Y') }}</td><td>{{ $e->diasDeAtraso() }} dias</td>
    </tr>
  @endforeach
</table>
<p style="margin:16px 0 0;">Cada leitor também recebeu um lembrete. <a href="{{ route('biblioteca.gestao.painel') }}">Abrir o Balcão da biblioteca</a></p>
<p style="margin:12px 0 0;font-size:12px;color:#5b6b62;">Aviso semanal da biblioteca (pode ser desligado no Balcão).</p>
@endsection
