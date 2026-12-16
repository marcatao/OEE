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
                // A versão nova do Entra ID é a nossa: a sincronização não baixa de volta. Se o Entra ainda não mudou
                // a versão, no pior caso ela baixa a mesma foto depois.
                $etag = $this->etagNoEntra($this->entra->clienteGraph(), (string) $usuario->entra_oid);
                if (is_string($etag)) {
                    $usuario->forceFill(['foto_entra_etag' => $etag])->saveQuietly();
                }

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

    /**
     * Entra ID → portal (pedido do usuário em 16/12/2026: "um atualiza o outro"): para cada usuário ATIVO com conta do
     * Entra ID, lê a versão da foto lá (`GET /users/{oid}/photo`, @odata.mediaEtag, token do APLICATIVO — User.Read.All
     * ou ProfilePhoto.ReadWrite.All). Versão diferente da última vista = baixa a foto e troca no portal. Sem foto no
     * Entra ID (404) não apaga a do portal. Na 1ª vez (sem versão guardada) quem já tem foto no portal só guarda a
     * versão (não troca: a do portal pode ter sido escolhida aqui e o envio ao Entra ter falhado).
     *
     * @return array{lidos: int, trocadas: int, marcadas: int, sem_foto: int, erros: int}
     */
    public function sincronizarDoEntra(?int $usuarioId = null): array
    {
        $r = ['lidos' => 0, 'trocadas' => 0, 'marcadas' => 0, 'sem_foto' => 0, 'erros' => 0];
        $cliente = $this->entra->clienteGraph();
        $consulta = Usuario::query()->where('ativo', true)->whereNotNull('entra_oid')->where('entra_oid', '<>', '')
            ->when($usuarioId, fn ($q) => $q->where('id', $usuarioId))->orderBy('id');

        foreach ($consulta->lazyById(100) as $usuario) {
            $r['lidos']++;
            try {
                $oid = (string) $usuario->entra_oid;
                $etag = $this->etagNoEntra($cliente, $oid);
                if ($etag === null) {
                    $r['sem_foto']++;

                    continue;
                }
                if ($etag === false) {
                    $r['erros']++;

                    continue;
                }
                if ($etag === $usuario->foto_entra_etag) {
                    continue;
                }
                if ($usuario->foto_entra_etag === null && $usuario->temFoto()) {
                    $usuario->forceFill(['foto_entra_etag' => $etag])->saveQuietly();
                    $r['marcadas']++;

                    continue;
                }
                $foto = $cliente->get('https://graph.microsoft.com/v1.0/users/'.rawurlencode($oid).'/photo/$value');
                if (! $foto->successful() || $foto->body() === '') {
                    $r['erros']++;

                    continue;
                }
                $this->perfil->guardarFoto($usuario, $this->quadrada($foto->body()), 'jpg');
                $usuario->foto_entra_etag = $etag;
                $usuario->saveQuietly();
                $r['trocadas']++;
            } catch (Throwable $e) {
                Log::warning('Foto não sincronizada do Entra ID', ['usuario' => $usuario->id, 'erro' => $e->getMessage()]);
                $r['erros']++;
            }
        }

        return $r;
    }

    /** Versão da foto no Entra ID; null = sem foto; false = não deu para ler. */
    private function etagNoEntra($cliente, string $oid): string|false|null
    {
        try {
            $resposta = $cliente->get('https://graph.microsoft.com/v1.0/users/'.rawurlencode($oid).'/photo');
            if ($resposta->status() === 404) {
                return null;
            }
            $etag = $resposta->successful() ? (($resposta->json() ?? [])['@odata.mediaEtag'] ?? null) : null;

            return is_string($etag) && $etag !== '' ? mb_substr($etag, 0, 200) : false;
        } catch (Throwable) {
            return false;
        }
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
