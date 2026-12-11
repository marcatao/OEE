package br.com.alumbra.oee.os

import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.widget.MediaController
import android.widget.VideoView
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.gestures.awaitEachGesture
import androidx.compose.foundation.gestures.awaitFirstDown
import androidx.compose.foundation.gestures.calculatePan
import androidx.compose.foundation.gestures.calculateZoom
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.pager.HorizontalPager
import androidx.compose.foundation.pager.rememberPagerState
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Close
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableFloatStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.produceState
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.input.pointer.positionChanged
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import br.com.alumbra.oee.api.ErroApi
import br.com.alumbra.oee.ui.Aviso
import br.com.alumbra.oee.ui.BarraTopo
import br.com.alumbra.oee.ui.Situacao
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import java.io.File

/**
 * Fotos e vídeos em tela cheia (0.25.0+; SS na "Avaliar SS" e OS no "Ver imagens"): desliza para o lado para o próximo,
 * "2 de 5" no topo; foto com zoom (dois dedos; toque duplo volta) e vídeo baixado para o cache e tocado com os
 * controles do Android (só o da página aberta).
 */
@Composable
fun GaleriaTelaCheia(
    itens: List<AnexoRemoto>,
    inicial: Int,
    imagemDe: suspend (Int) -> ByteArray?,
    baixarVideo: suspend (AnexoRemoto, File) -> Unit,
    aoFechar: () -> Unit,
) {
    if (itens.isEmpty()) return
    val pager = rememberPagerState(initialPage = inicial.coerceIn(0, itens.lastIndex)) { itens.size }
    Dialog(onDismissRequest = aoFechar, properties = DialogProperties(usePlatformDefaultWidth = false)) {
        Box(Modifier.fillMaxSize().background(Color.Black)) {
            HorizontalPager(pager, Modifier.fillMaxSize()) { pagina ->
                val a = itens[pagina]
                if (a.video) VideoRemoto(a, ativo = pager.currentPage == pagina, baixarVideo) else FotoComZoom(a, imagemDe)
            }
            Row(Modifier.align(Alignment.TopEnd).statusBarsPadding().padding(8.dp), verticalAlignment = Alignment.CenterVertically) {
                Text("${pager.currentPage + 1} de ${itens.size} · ${itens[pager.currentPage].nome}", color = Color.White,
                    style = MaterialTheme.typography.bodyMedium, maxLines = 1, modifier = Modifier.weight(1f, fill = false))
                IconButton(onClick = aoFechar) { Icon(Icons.Filled.Close, "Fechar", tint = Color.White) }
            }
        }
    }
}

@Composable
private fun FotoComZoom(a: AnexoRemoto, imagemDe: suspend (Int) -> ByteArray?) {
    var erro by remember(a.id) { mutableStateOf<String?>(null) }
    val imagem by produceState<Bitmap?>(null, a.id) {
        value = imagemDe(a.id)?.let { b -> withContext(Dispatchers.Default) { reduzida(b, 2048) } } ?: run { erro = "Não foi possível abrir a foto."; null }
    }
    var escala by remember(a.id) { mutableFloatStateOf(1f) }
    var deslocamento by remember(a.id) { mutableStateOf(Offset.Zero) }
    Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
        when {
            erro != null -> Aviso(erro!!, Situacao.ERRO, Modifier.padding(16.dp))
            imagem != null -> Image(
                imagem!!.asImageBitmap(), a.nome, contentScale = ContentScale.Fit,
                modifier = Modifier.fillMaxSize()
                    .pointerInput(a.id) { detectTapGestures(onDoubleTap = { escala = 1f; deslocamento = Offset.Zero }) }
                    // Dois dedos = zoom; com zoom, um dedo arrasta a foto. Sem zoom, um dedo fica para deslizar à próxima.
                    .pointerInput(a.id) {
                        awaitEachGesture {
                            awaitFirstDown(requireUnconsumed = false)
                            do {
                                val evento = awaitPointerEvent()
                                if (evento.changes.count { it.pressed } >= 2 || escala > 1f) {
                                    escala = (escala * evento.calculateZoom()).coerceIn(1f, 5f)
                                    deslocamento = if (escala > 1f) deslocamento + evento.calculatePan() else Offset.Zero
                                    evento.changes.forEach { if (it.positionChanged()) it.consume() }
                                }
                            } while (evento.changes.any { it.pressed })
                        }
                    }
                    .graphicsLayer(scaleX = escala, scaleY = escala, translationX = deslocamento.x, translationY = deslocamento.y),
            )
            else -> Carregando("Abrindo a foto…")
        }
    }
}

@Composable
private fun VideoRemoto(a: AnexoRemoto, ativo: Boolean, baixarVideo: suspend (AnexoRemoto, File) -> Unit) {
    val ctx = LocalContext.current
    var erro by remember(a.id) { mutableStateOf<String?>(null) }
    val arquivo by produceState<File?>(null, a.id, ativo) {
        if (!ativo) return@produceState
        val destino = File(File(ctx.cacheDir, "anexos-remotos").apply { mkdirs() }, "${a.id}-${a.nome.substringAfterLast('/')}".take(80))
        value = try {
            baixarVideo(a, destino)
            destino
        } catch (e: ErroApi) {
            erro = e.message
            null
        }
    }
    Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
        when {
            erro != null -> Aviso(erro!!, Situacao.ERRO, Modifier.padding(16.dp))
            arquivo != null && ativo -> AndroidView(
                factory = { c ->
                    VideoView(c).apply {
                        setMediaController(MediaController(c).also { it.setAnchorView(this) })
                        setVideoPath(arquivo!!.absolutePath)
                        setOnPreparedListener { start() }
                    }
                },
                modifier = Modifier.fillMaxWidth().heightIn(min = 200.dp),
            )
            else -> Carregando("Baixando o vídeo…")
        }
    }
}

@Composable
private fun Carregando(texto: String) {
    Column(horizontalAlignment = Alignment.CenterHorizontally) {
        CircularProgressIndicator()
        Spacer(Modifier.height(10.dp))
        Text(texto, color = Color.White)
    }
}

/**
 * "Ver imagens (N)" da OS: as miniaturas de todas as fotos e vídeos da OS (os da SS e os anexados depois); tocar abre a
 * galeria em tela cheia.
 */
@OptIn(ExperimentalLayoutApi::class)
@Composable
fun TelaImagensOs(
    titulo: String,
    carregar: suspend () -> List<AnexoRemoto>,
    imagemDe: suspend (Int) -> ByteArray?,
    baixarVideo: suspend (AnexoRemoto, File) -> Unit,
    aoFechar: () -> Unit,
) {
    var erro by remember { mutableStateOf<String?>(null) }
    val itens by produceState<List<AnexoRemoto>?>(null) {
        value = try {
            carregar()
        } catch (e: ErroApi) {
            erro = e.message
            emptyList()
        }
    }
    var aberto by remember { mutableStateOf<Int?>(null) }
    Dialog(onDismissRequest = aoFechar, properties = DialogProperties(usePlatformDefaultWidth = false)) {
        Surface(Modifier.fillMaxSize(), color = MaterialTheme.colorScheme.background) {
            Column(Modifier.fillMaxSize()) {
                BarraTopo(titulo, itens?.let { "${it.size} foto(s) e vídeo(s)" }, aoFechar)
                Column(Modifier.verticalScroll(rememberScrollState()).padding(16.dp).navigationBarsPadding(),
                    verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    erro?.let { Aviso(it, Situacao.ERRO) }
                    val lista = itens
                    when {
                        lista == null -> Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.Center) { CircularProgressIndicator() }
                        lista.isEmpty() -> Text("Esta OS não tem fotos nem vídeos.", color = MaterialTheme.colorScheme.onSurfaceVariant)
                        else -> FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            lista.forEachIndexed { i, a -> MiniaturaRemota(a, imagemDe) { aberto = i } }
                        }
                    }
                }
            }
        }
    }
    val lista = itens
    if (aberto != null && lista != null) GaleriaTelaCheia(lista, aberto!!, imagemDe, baixarVideo) { aberto = null }
}

/** Decodifica a imagem já reduzida (lado maior até [lado] px), para não estourar a memória com fotos grandes. */
internal fun reduzida(bytes: ByteArray, lado: Int): Bitmap? {
    val limites = BitmapFactory.Options().apply { inJustDecodeBounds = true }
    BitmapFactory.decodeByteArray(bytes, 0, bytes.size, limites)
    var amostra = 1
    while (maxOf(limites.outWidth, limites.outHeight) / (amostra * 2) >= lado) amostra *= 2
    return BitmapFactory.decodeByteArray(bytes, 0, bytes.size, BitmapFactory.Options().apply { inSampleSize = amostra })
}
