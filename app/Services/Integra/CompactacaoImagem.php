<?php

namespace App\Services\Integra;

use GdImage;
use Throwable;

/**
 * Compactação MÁXIMA das imagens importadas da Intranet sem perda de qualidade visível (pedido do usuário em
 * 11/12/2026). Regra única, usada pelo ImportadorIntegra para os arquivos das pastas da Intranet e para as imagens
 * coladas no texto (data:image;base64):
 *
 * - lado maior até `integra.imagem_lado_max` (1920 px: mais que a largura do mural em qualquer tela);
 * - FOTO (JPEG): WebP com qualidade `integra.webp_qualidade_foto` (82 ≈ JPEG 90 a olho nu), orientação do EXIF aplicada;
 * - DESENHO/TEXTO/print (PNG, GIF parado, BMP, WebP): WebP SEM perdas; se ficar muito maior que o WebP com qualidade
 *   `integra.webp_qualidade_grafico` (90), vale o de qualidade 90 (foto salva como PNG). Transparência mantida;
 * - nunca maior que o original: se nada ficou menor (e não precisou reduzir), fica o arquivo como veio;
 * - GIF animado, formato que o GD não lê ou imagem gigante demais para a memória: fica como veio.
 */
class CompactacaoImagem
{
    /** Acima disso (pixels) não abre no GD (memória): fica como veio. */
    private const MAX_PIXELS = 40_000_000;

    /** O sem perdas vale enquanto não passar disso × o WebP com qualidade alta. */
    private const FOLGA_SEM_PERDAS = 1.25;

    /** @return array{conteudo: string, tipo: string, extensao: string, compactada: bool} */
    public function compactar(string $bytes): array
    {
        $info = @getimagesizefromstring($bytes);
        $tipoOriginal = $info['mime'] ?? 'application/octet-stream';
        $original = ['conteudo' => $bytes, 'tipo' => $tipoOriginal, 'extensao' => $this->extensao($tipoOriginal), 'compactada' => false];
        if ($info === false || ! function_exists('imagewebp') || ! function_exists('imagecreatefromstring')
            || $info[0] * $info[1] > self::MAX_PIXELS || ($tipoOriginal === 'image/gif' && $this->gifAnimado($bytes))) {
            return $original;
        }
        try {
            $img = @imagecreatefromstring($bytes);
            if (! $img instanceof GdImage) {
                return $original;
            }
            if ($tipoOriginal === 'image/jpeg') {
                $img = $this->orientar($img, $bytes);
            }
            [$img, $reduziu] = $this->reduzir($img, (int) config('integra.imagem_lado_max', 1920));

            if ($tipoOriginal === 'image/jpeg') {
                $melhor = $this->webp($img, (int) config('integra.webp_qualidade_foto', 82));
            } else {
                $comPerdas = $this->webp($img, (int) config('integra.webp_qualidade_grafico', 90));
                $semPerdas = defined('IMG_WEBP_LOSSLESS') ? $this->webp($img, IMG_WEBP_LOSSLESS) : '';
                $melhor = $semPerdas !== '' && strlen($semPerdas) <= strlen($comPerdas) * self::FOLGA_SEM_PERDAS ? $semPerdas : $comPerdas;
            }
            imagedestroy($img);
        } catch (Throwable) {
            return $original;
        }
        if ($melhor === '' || (! $reduziu && strlen($melhor) >= strlen($bytes))) {
            return $original;
        }

        return ['conteudo' => $melhor, 'tipo' => 'image/webp', 'extensao' => 'webp', 'compactada' => true];
    }

    public function extensao(string $tipo): string
    {
        return match ($tipo) {
            'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp', 'image/bmp', 'image/x-ms-bmp' => 'bmp',
            default => 'jpg',
        };
    }

    private function webp(GdImage $img, int $qualidade): string
    {
        ob_start();
        $ok = imagewebp($img, null, $qualidade);
        $saida = (string) ob_get_clean();

        return $ok ? $saida : '';
    }

    /** @return array{0: GdImage, 1: bool} imagem (truecolor, com transparência) e se foi reduzida */
    private function reduzir(GdImage $img, int $ladoMax): array
    {
        $l = imagesx($img);
        $a = imagesy($img);
        $escala = $ladoMax > 0 ? min(1, $ladoMax / max($l, $a, 1)) : 1;
        if ($escala >= 1 && imageistruecolor($img)) {
            imagealphablending($img, false);
            imagesavealpha($img, true);

            return [$img, false];
        }
        $nl = max(1, (int) round($l * $escala));
        $na = max(1, (int) round($a * $escala));
        $nova = imagecreatetruecolor($nl, $na);
        imagealphablending($nova, false);
        imagesavealpha($nova, true);
        imagefill($nova, 0, 0, imagecolorallocatealpha($nova, 255, 255, 255, 127));
        imagecopyresampled($nova, $img, 0, 0, 0, 0, $nl, $na, $l, $a);
        imagedestroy($img);

        return [$nova, $escala < 1];
    }

    /** Foto de celular "deitada" no EXIF: gira de verdade (o WebP não leva o EXIF). */
    private function orientar(GdImage $img, string $bytes): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $img;
        }
        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));
        $angulo = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180, 6 => -90, 8 => 90, default => 0,
        };
        if ($angulo === 0) {
            return $img;
        }
        $girada = imagerotate($img, $angulo, 0);
        if ($girada instanceof GdImage) {
            imagedestroy($img);

            return $girada;
        }

        return $img;
    }

    /** GIF com mais de um quadro (Graphic Control Extension + descritor de imagem repetidos). */
    private function gifAnimado(string $bytes): bool
    {
        return preg_match_all('/\x00\x21\xF9\x04.{4}\x00[\x2C\x21]/s', $bytes) > 1;
    }
}
