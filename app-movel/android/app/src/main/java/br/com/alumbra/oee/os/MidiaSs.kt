package br.com.alumbra.oee.os

import android.content.Context
import android.content.Intent
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.ImageDecoder
import android.graphics.Matrix
import android.media.MediaMetadataRetriever
import android.net.Uri
import android.os.Build
import android.os.Handler
import android.os.Looper
import android.provider.MediaStore
import androidx.activity.result.contract.ActivityResultContracts
import androidx.core.content.FileProvider
import androidx.exifinterface.media.ExifInterface
import androidx.media3.common.MediaItem
import androidx.media3.common.MimeTypes
import androidx.media3.common.util.UnstableApi
import androidx.media3.effect.Presentation
import androidx.media3.transformer.Composition
import androidx.media3.transformer.DefaultEncoderFactory
import androidx.media3.transformer.EditedMediaItem
import androidx.media3.transformer.Effects
import androidx.media3.transformer.ExportException
import androidx.media3.transformer.ExportResult
import androidx.media3.transformer.Transformer
import androidx.media3.transformer.VideoEncoderSettings
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.suspendCancellableCoroutine
import kotlinx.coroutines.withContext
import java.io.File
import java.util.UUID
import kotlin.coroutines.resume

/**
 * Fotos e vídeos da abertura da SS, COMPACTADOS no celular antes de enviar (o portal aceita no máximo ~20 MB por envio
 * e o servidor guarda menos):
 * - foto: lado maior até [LADO_FOTO] px, JPEG qualidade [QUALIDADE_FOTO], já na orientação certa (EXIF);
 * - vídeo: gravado com no máximo [SEGUNDOS_VIDEO] s e recompactado para 720p H.264 a ~[BITRATE_VIDEO] bit/s (Media3
 *   Transformer); se não der para recompactar (aparelho sem suporte), vai como está, se couber no limite.
 * Os arquivos ficam no cache do app (pasta "anexos") e são apagados depois do envio.
 */
object MidiaSs {
    const val LADO_FOTO = 1600
    const val QUALIDADE_FOTO = 75
    const val SEGUNDOS_VIDEO = 45
    const val BITRATE_VIDEO = 1_500_000
    private const val ALTURA_VIDEO = 720

    fun pasta(ctx: Context): File = File(ctx.cacheDir, "anexos").apply { mkdirs() }

    /** Arquivo novo na pasta dos anexos e o endereço que a câmera usa para gravar nele (FileProvider). */
    fun novoArquivo(ctx: Context, extensao: String): Pair<File, Uri> {
        val f = File(pasta(ctx), "${UUID.randomUUID()}.$extensao")
        return f to FileProvider.getUriForFile(ctx, "${ctx.packageName}.arquivos", f)
    }

    /** Apaga os anexos que ficaram no cache (depois de enviar ou ao sair da tela). */
    fun limpar(ctx: Context) {
        pasta(ctx).listFiles()?.forEach { it.delete() }
    }

    /** Foto (da câmera ou da galeria) → JPEG reduzido. Devolve o anexo pronto ou null se não conseguiu ler. */
    suspend fun foto(ctx: Context, origem: Uri): AnexoSs? = withContext(Dispatchers.IO) {
        runCatching {
            val bitmap = lerFoto(ctx, origem) ?: return@runCatching null
            val (destino, _) = novoArquivo(ctx, "jpg")
            destino.outputStream().use { bitmap.compress(Bitmap.CompressFormat.JPEG, QUALIDADE_FOTO, it) }
            bitmap.recycle()
            AnexoSs(destino, "foto-${destino.nameWithoutExtension.take(8)}.jpg", "image/jpeg", video = false)
        }.getOrNull()
    }

    /** Lê a foto já reduzida (lado maior até [lado] px) e na orientação certa; também usada no recorte da foto de perfil. */
    internal fun lerFoto(ctx: Context, origem: Uri, lado: Int = LADO_FOTO): Bitmap? {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
            // O ImageDecoder já aplica a orientação do EXIF e reduz na leitura (pouca memória).
            return ImageDecoder.decodeBitmap(ImageDecoder.createSource(ctx.contentResolver, origem)) { dec, info, _ ->
                val escala = minOf(1f, lado.toFloat() / maxOf(info.size.width, info.size.height))
                dec.setTargetSize(maxOf(1, (info.size.width * escala).toInt()), maxOf(1, (info.size.height * escala).toInt()))
                dec.allocator = ImageDecoder.ALLOCATOR_SOFTWARE
            }
        }
        // Android 8 e 8.1: lê reduzido em potência de 2, ajusta o tamanho e gira pelo EXIF.
        val limites = BitmapFactory.Options().apply { inJustDecodeBounds = true }
        ctx.contentResolver.openInputStream(origem)?.use { BitmapFactory.decodeStream(it, null, limites) }
        var amostra = 1
        while (maxOf(limites.outWidth, limites.outHeight) / (amostra * 2) >= lado) amostra *= 2
        val lida = ctx.contentResolver.openInputStream(origem)?.use {
            BitmapFactory.decodeStream(it, null, BitmapFactory.Options().apply { inSampleSize = amostra })
        } ?: return null
        val graus = ctx.contentResolver.openInputStream(origem)?.use {
            when (ExifInterface(it).getAttributeInt(ExifInterface.TAG_ORIENTATION, ExifInterface.ORIENTATION_NORMAL)) {
                ExifInterface.ORIENTATION_ROTATE_90 -> 90f
                ExifInterface.ORIENTATION_ROTATE_180 -> 180f
                ExifInterface.ORIENTATION_ROTATE_270 -> 270f
                else -> 0f
            }
        } ?: 0f
        val escala = minOf(1f, lado.toFloat() / maxOf(lida.width, lida.height))
        val m = Matrix().apply { postScale(escala, escala); postRotate(graus) }
        return Bitmap.createBitmap(lida, 0, 0, lida.width, lida.height, m, true).also { if (it !== lida) lida.recycle() }
    }

    /**
     * Vídeo (da câmera ou da galeria) → 720p H.264 recompactado. Se o original já é pequeno (< 4 MB) ou a recompactação
     * falhar ou não diminuir, usa o original. [aoProgresso] de 0 a 1 enquanto recompacta.
     */
    @androidx.annotation.OptIn(UnstableApi::class)
    suspend fun video(ctx: Context, origem: Uri): AnexoSs? {
        val original = withContext(Dispatchers.IO) { copiarSePreciso(ctx, origem) } ?: return null
        if (original.length() < 4L * 1024 * 1024) return AnexoSs(original, "video-${original.nameWithoutExtension.take(8)}.mp4", "video/mp4", video = true)
        val (destino, _) = novoArquivo(ctx, "mp4")
        val ok = suspendCancellableCoroutine { cont ->
            Handler(Looper.getMainLooper()).post {
                runCatching {
                    val transformer = Transformer.Builder(ctx)
                        .setVideoMimeType(MimeTypes.VIDEO_H264)
                        .setAudioMimeType(MimeTypes.AUDIO_AAC)
                        .setEncoderFactory(
                            DefaultEncoderFactory.Builder(ctx)
                                .setRequestedVideoEncoderSettings(VideoEncoderSettings.Builder().setBitrate(BITRATE_VIDEO).build())
                                .setEnableFallback(true)
                                .build(),
                        )
                        .addListener(object : Transformer.Listener {
                            override fun onCompleted(composition: Composition, exportResult: ExportResult) {
                                if (cont.isActive) cont.resume(true)
                            }

                            override fun onError(composition: Composition, exportResult: ExportResult, exportException: ExportException) {
                                if (cont.isActive) cont.resume(false)
                            }
                        })
                        .build()
                    val item = EditedMediaItem.Builder(MediaItem.fromUri(Uri.fromFile(original)))
                        .setEffects(Effects(emptyList(), listOf(Presentation.createForHeight(ALTURA_VIDEO))))
                        .build()
                    transformer.start(item, destino.absolutePath)
                    cont.invokeOnCancellation { Handler(Looper.getMainLooper()).post { transformer.cancel() } }
                }.onFailure { if (cont.isActive) cont.resume(false) }
            }
        }
        return if (ok && destino.length() in 1 until original.length()) {
            original.delete()
            AnexoSs(destino, "video-${destino.nameWithoutExtension.take(8)}.mp4", "video/mp4", video = true)
        } else {
            destino.delete()
            AnexoSs(original, "video-${original.nameWithoutExtension.take(8)}.mp4", "video/mp4", video = true)
        }
    }

    /** O vídeo da galeria vem como content://: copia para o cache (o da câmera já está lá). */
    private fun copiarSePreciso(ctx: Context, origem: Uri): File? {
        val pasta = pasta(ctx)
        if (origem.scheme == "file") return File(origem.path!!)
        val nome = origem.lastPathSegment?.substringAfterLast('/')
        pasta.listFiles()?.firstOrNull { it.name == nome && it.length() > 0 }?.let { return it } // gravado pela câmera (FileProvider)
        val destino = File(pasta, "${UUID.randomUUID()}.mp4")
        ctx.contentResolver.openInputStream(origem)?.use { e -> destino.outputStream().use { e.copyTo(it) } } ?: return null
        return destino.takeIf { it.length() > 0 }
    }

    /** Miniatura para a lista de anexos da tela (foto reduzida ou o primeiro quadro do vídeo). */
    suspend fun miniatura(anexo: AnexoSs, lado: Int = 240): Bitmap? = withContext(Dispatchers.IO) {
        runCatching {
            if (anexo.video) {
                MediaMetadataRetriever().run {
                    try {
                        setDataSource(anexo.arquivo.absolutePath)
                        getFrameAtTime(0)?.let { Bitmap.createScaledBitmap(it, lado, lado * it.height / maxOf(1, it.width), true) }
                    } finally {
                        release()
                    }
                }
            } else {
                val o = BitmapFactory.Options().apply { inJustDecodeBounds = true }
                BitmapFactory.decodeFile(anexo.arquivo.absolutePath, o)
                var amostra = 1
                while (maxOf(o.outWidth, o.outHeight) / (amostra * 2) >= lado) amostra *= 2
                BitmapFactory.decodeFile(anexo.arquivo.absolutePath, BitmapFactory.Options().apply { inSampleSize = amostra })
            }
        }.getOrNull()
    }

    /** Duração do vídeo em segundos (para mostrar na miniatura). */
    fun segundos(anexo: AnexoSs): Long? = if (!anexo.video) null else runCatching {
        MediaMetadataRetriever().run {
            try {
                setDataSource(anexo.arquivo.absolutePath)
                extractMetadata(MediaMetadataRetriever.METADATA_KEY_DURATION)?.toLongOrNull()?.div(1000)
            } finally {
                release()
            }
        }
    }.getOrNull()
}

/** Gravar vídeo pela câmera com limite de tempo (o contrato padrão não deixa passar o limite). */
class GravarVideo : ActivityResultContracts.CaptureVideo() {
    override fun createIntent(context: Context, input: Uri): Intent =
        super.createIntent(context, input)
            .putExtra(MediaStore.EXTRA_DURATION_LIMIT, MidiaSs.SEGUNDOS_VIDEO)
            .putExtra(MediaStore.EXTRA_VIDEO_QUALITY, 1)
}
