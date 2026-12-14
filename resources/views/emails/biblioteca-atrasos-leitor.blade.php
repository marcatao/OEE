@extends('emails.layout', ['topo' => config('biblioteca.nome')])

@section('corpo')
<p style="margin:0 0 12px;font-size:18px;font-weight:600;">Hora de devolver {{ $emprestimos->count() === 1 ? 'o livro' : 'os livros' }}</p>
<p style="margin:0 0 12px;">Olá, {{ $nome }}. {{ $emprestimos->count() === 1 ? 'Este livro emprestado da biblioteca está' : 'Estes livros emprestados da biblioteca estão' }} com a devolução atrasada:</p>
<ul style="margin:0 0 12px;padding-left:18px;">
  @foreach ($emprestimos as $e)
    <li><strong>{{ $e->livro->titulo }}</strong> — devia voltar em {{ $e->devolucao_prevista->format('d/m/Y') }} ({{ $e->diasDeAtraso() }} dias de atraso)</li>
  @endforeach
</ul>
<p style="margin:0;">Devolva à Gestão de RH, por favor, para outras pessoas também poderem ler. <a href="{{ $link }}">Ver na biblioteca</a></p>
@endsection
