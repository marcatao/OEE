<?php

namespace App\Services;

use App\Models\Usuario;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Troca da foto do usuário (pedido do usuário em 12/12/2026) — regra ÚNICA do "Meu perfil" do portal e do perfil do
 * aplicativo: a imagem vira JPEG quadrado (corte no centro, se não vier quadrada; o app já manda recortada com zoom) de
 * até LADO px, fica no portal (PerfilEntra::guardarFoto) e é enviada também ao Microsoft Entra ID
 * (PUT /users/{entra_oid}/photo/$value com o token do APLICATIVO; permissão ProfilePhoto.ReadWrite.All). Falha no Entra
 * ID não desfaz a troca no portal: volta só o aviso.
 */
class FotoPerfil
{
    public const LADO = 648; // tamanho que o Microsoft 365 usa nas fotos grandes

    public const MAX_KB = 8192;

    public function __construct(private PerfilEntra $perfil, private ImportadorUsuariosEntra $entra) {}

    /**
     * @return array{entra: bool, mensagem: string}
     *
     * @throws ValidationException imagem inválida
     */
    public function trocar(Usuario $usuario, string $bytes): array
    {
        $jpeg = $this->quadrada($bytes);
        $this->perfil->guardarFoto($usuario, $jpeg, 'jpg');
        $usuario->save();

        return $this->enviarAoEntra($usuario, $jpeg);
    }

    /** Envia a foto ao Entra ID. Nunca lança erro. @return array{entra: bool, mensagem: string} */
    public function enviarAoEntra(Usuario $usuario, string $jpeg): array
    {
        if (! config('services.azure.atualizar_foto', true) || ! $usuario->entra_oid) {
            return ['entra' => false, 'mensagem' => 'Foto atualizada no portal.'];
        }
        try {
            $resposta = $this->entra->clienteGraph()->timeout(20)->withBody($jpeg, 'image/jpeg')
                ->put('https://graph.microsoft.com/v1.0/users/'.rawurlencode((string) $usuario->entra_oid).'/photo/$value');
            if ($resposta->successful()) {
                return ['entra' => true, 'mensagem' => 'Foto atualizada no portal e no Microsoft 365 (Entra ID).'];
            }
            Log::warning('Foto não atualizada no Entra ID', ['usuario' => $usuario->id, 'status' => $resposta->status(),
                'erro' => mb_substr((string) $resposta->json('error.code'), 0, 100)]);
            $motivo = in_array($resposta->status(), [401, 403], true)
                ? 'o aplicativo do portal ainda não tem a permissão ProfilePhoto.ReadWrite.All no Entra ID'
                : 'o Microsoft 365 respondeu '.$resposta->status();
        } catch (Throwable $e) {
            Log::warning('Foto não atualizada no Entra ID', ['usuario' => $usuario->id, 'erro' => $e->getMessage()]);
            $motivo = 'não foi possível falar com o Microsoft 365';
        }

        return ['entra' => false, 'mensagem' => "Foto atualizada no portal. No Microsoft 365 não mudou: {$motivo}."];
    }

    /** JPEG quadrado (corte central) de até LADO px. @throws ValidationException */
    public function quadrada(string $bytes): string
    {
        $img = function_exists('imagecreatefromstring') ? @imagecreatefromstring($bytes) : false;
        if ($img === false) {
            throw ValidationException::withMessages(['foto' => 'A foto precisa ser uma imagem JPG, PNG ou WEBP.']);
        }
        $l = imagesx($img);
        $a = imagesy($img);
        $lado = min($l, $a);
        $saida = min(self::LADO, $lado);
        $nova = imagecreatetruecolor($saida, $saida);
        imagefill($nova, 0, 0, imagecolorallocate($nova, 255, 255, 255)); // PNG transparente vira fundo branco
        imagecopyresampled($nova, $img, 0, 0, intdiv($l - $lado, 2), intdiv($a - $lado, 2), $saida, $saida, $lado, $lado);
        imagedestroy($img);
        ob_start();
        imagejpeg($nova, null, 88);
        $jpeg = (string) ob_get_clean();
        imagedestroy($nova);

        return $jpeg;
    }
}
