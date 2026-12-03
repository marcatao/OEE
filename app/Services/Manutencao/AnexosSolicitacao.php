<?php

namespace App\Services\Manutencao;

use App\Http\Controllers\Manutencao\InteracaoController;
use App\Models\Manutencao\AnexoInteracaoOs;
use App\Models\Manutencao\AnexoSolicitacao;
use App\Models\Manutencao\InteracaoOs;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Usuario;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Fotos e vídeos da abertura da SS (portal e aplicativo; pedido do usuário em 03/12/2026). Regra única:
 * - só imagens e vídeos, até MAX_ARQUIVOS por SS e o limite de upload do servidor (InteracaoController::limiteKb);
 * - fotos grandes são RECOMPACTADAS no servidor (JPEG, lado maior até LADO_MAX px) para ocupar pouco espaço — o app já
 *   envia compactado, isto cobre o portal e fotos antigas do celular;
 * - ficam no disco privado "local" (ss-anexos/{ss}) e, quando a SS vira OS, entram numa interação da OS (os mesmos
 *   arquivos, sem cópia) e no histórico.
 */
final class AnexosSolicitacao
{
    public const MAX_ARQUIVOS = 8;

    public const LADO_MAX = 1600;

    public const QUALIDADE_JPEG = 78;

    public const MIMES = 'jpg,jpeg,png,webp,heic,heif,gif,mp4,mov,3gp,webm,m4v';

    /** Regras de validação dos arquivos (campo anexos[]). */
    public static function regras(): array
    {
        return [
            'anexos' => ['nullable', 'array', 'max:'.self::MAX_ARQUIVOS],
            'anexos.*' => ['file', 'max:'.InteracaoController::limiteKb(), 'mimes:'.self::MIMES],
        ];
    }

    public static function mensagens(): array
    {
        return [
            'anexos.max' => 'Envie até '.self::MAX_ARQUIVOS.' fotos ou vídeos.',
            'anexos.*.max' => 'Cada arquivo pode ter até '.number_format(InteracaoController::limiteKb() / 1024, 0, ',', '.').' MB.',
            'anexos.*.mimes' => 'Anexe só fotos ou vídeos.',
            'anexos.*.uploaded' => 'O arquivo não chegou ao servidor (passou do limite de tamanho?).',
        ];
    }

    /**
     * Grava os arquivos na SS. Devolve os caminhos gravados (para apagar se a transação de quem chamou falhar).
     *
     * @param  list<UploadedFile>  $arquivos
     * @return list<string>
     */
    public function gravar(SolicitacaoServico $ss, array $arquivos, Usuario $por): array
    {
        $gravados = [];
        foreach ($arquivos as $arquivo) {
            $nome = mb_substr($arquivo->getClientOriginalName() ?: 'anexo', 0, 200);
            $mime = (string) $arquivo->getMimeType();
            if (str_starts_with($mime, 'image/') && ($jpeg = $this->compactarImagem($arquivo->getRealPath()))) {
                // Foto recompactada: JPEG menor no lugar do original.
                $caminho = "ss-anexos/{$ss->id}/".Str::uuid()->toString().'.jpg';
                Storage::disk('local')->put($caminho, $jpeg);
                $gravados[] = $caminho;
                AnexoSolicitacao::create(['solicitacao_id' => $ss->id, 'usuario_id' => $por->id,
                    'nome' => preg_replace('/\.[^.]+$/', '', $nome).'.jpg', 'caminho' => $caminho, 'mime' => 'image/jpeg', 'tamanho' => strlen($jpeg)]);

                continue;
            }
            // Extensão pelo CONTEÚDO (o nome do cliente pode dizer ".php"); o nome original fica só para exibir.
            $extensao = strtolower($arquivo->extension() ?: 'bin');
            $caminho = $arquivo->storeAs("ss-anexos/{$ss->id}", Str::uuid()->toString().'.'.$extensao, 'local');
            $gravados[] = $caminho;
            AnexoSolicitacao::create(['solicitacao_id' => $ss->id, 'usuario_id' => $por->id, 'nome' => $nome,
                'caminho' => $caminho, 'mime' => $mime, 'tamanho' => (int) $arquivo->getSize()]);
        }

        return $gravados;
    }

    /**
     * Foto em JPEG com o lado maior até LADO_MAX e qualidade QUALIDADE_JPEG, só se ficar MENOR que o original (ou se o
     * formato não for JPEG/PNG/WebP comum). Sem GD ou formato que o GD não lê (ex.: HEIC): null = guarda como veio.
     */
    public function compactarImagem(string $arquivo): ?string
    {
        if (! function_exists('imagecreatefromstring') || ! is_file($arquivo)) {
            return null;
        }
        $bytes = (string) file_get_contents($arquivo);
        $img = @imagecreatefromstring($bytes);
        if ($img === false) {
            return null;
        }
        $l = imagesx($img);
        $a = imagesy($img);
        $escala = min(1, self::LADO_MAX / max($l, $a, 1));
        if ($escala < 1) {
            $nova = imagecreatetruecolor(max(1, (int) round($l * $escala)), max(1, (int) round($a * $escala)));
            imagefill($nova, 0, 0, imagecolorallocate($nova, 255, 255, 255)); // PNG transparente vira fundo branco
            imagecopyresampled($nova, $img, 0, 0, 0, 0, imagesx($nova), imagesy($nova), $l, $a);
            imagedestroy($img);
            $img = $nova;
        }
        ob_start();
        imagejpeg($img, null, self::QUALIDADE_JPEG);
        $jpeg = (string) ob_get_clean();
        imagedestroy($img);

        return $jpeg !== '' && strlen($jpeg) < strlen($bytes) ? $jpeg : null;
    }

    /**
     * A SS virou OS: os anexos entram numa interação da OS (mesmos arquivos) em nome do solicitante. Nada a fazer sem
     * anexos. Devolve quantos entraram.
     */
    public function levarParaOs(SolicitacaoServico $ss, OrdemServico $os): int
    {
        $anexos = AnexoSolicitacao::where('solicitacao_id', $ss->id)->orderBy('id')->get();
        if ($anexos->isEmpty()) {
            return 0;
        }
        $interacao = InteracaoOs::create([
            'ordem_servico_id' => $os->id,
            'usuario_id' => $ss->solicitante_id,
            'texto' => "Fotos e vídeos enviados na abertura da solicitação {$ss->numeroFormatado()}.",
        ]);
        foreach ($anexos as $a) {
            AnexoInteracaoOs::create(['interacao_id' => $interacao->id, 'nome' => $a->nome, 'caminho' => $a->caminho,
                'mime' => $a->mime, 'tamanho' => (int) $a->tamanho]);
        }

        return $anexos->count();
    }

    /** "2 fotos e 1 vídeo" (para o histórico). */
    public static function resumo(iterable $anexos): string
    {
        $fotos = 0;
        $videos = 0;
        foreach ($anexos as $a) {
            str_starts_with((string) ($a->mime ?? ''), 'video/') ? $videos++ : $fotos++;
        }
        $partes = array_filter([$fotos ? $fotos.' foto'.($fotos > 1 ? 's' : '') : null, $videos ? $videos.' vídeo'.($videos > 1 ? 's' : '') : null]);

        return implode(' e ', $partes);
    }
}
