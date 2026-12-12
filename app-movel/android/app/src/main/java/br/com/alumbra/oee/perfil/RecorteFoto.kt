package br.com.alumbra.oee.perfil

import android.graphics.Bitmap
import android.graphics.Matrix
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.gestures.detectTransformGestures
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Slider
import androidx.compose.material3.SliderDefaults
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableFloatStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Rect
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.PathFillType
import androidx.compose.ui.graphics.asAndroidBitmap
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.unit.IntOffset
import androidx.compose.ui.unit.IntSize
import androidx.compose.ui.unit.dp
import br.com.alumbra.oee.R
import br.com.alumbra.oee.ui.BotaoPrincipal
import br.com.alumbra.oee.ui.CoresOee
import java.io.ByteArrayOutputStream
import kotlin.math.max
import kotlin.math.min
import kotlin.math.roundToInt

/** Pedaço quadrado da imagem original que vira a foto (em pixels da imagem). */
data class AreaRecorte(val x: Int, val y: Int, val lado: Int)

/**
 * Contas do recorte (sem Android, para os testes): a imagem [largura] × [altura] cobre o quadro de [quadro] px com a
 * escala base (a menor que cobre) × [zoom] e é arrastada por [dx], [dy] a partir do centro. O arraste é limitado para a
 * imagem nunca deixar sobra dentro do quadro.
 */
object CalculoRecorte {
    const val ZOOM_MAX = 4f

    fun escalaBase(largura: Int, altura: Int, quadro: Float): Float = max(quadro / largura, quadro / altura)

    /** Arraste permitido (cada eixo vai de −limite a +limite). */
    fun limitar(largura: Int, altura: Int, quadro: Float, zoom: Float, dx: Float, dy: Float): Pair<Float, Float> {
        val s = escalaBase(largura, altura, quadro) * zoom
        val mx = max(0f, (largura * s - quadro) / 2f)
        val my = max(0f, (altura * s - quadro) / 2f)
        return dx.coerceIn(-mx, mx) to dy.coerceIn(-my, my)
    }

    fun area(largura: Int, altura: Int, quadro: Float, zoom: Float, dx: Float, dy: Float): AreaRecorte {
        val s = escalaBase(largura, altura, quadro) * zoom
        val lado = min(min(largura, altura), (quadro / s).roundToInt()).coerceAtLeast(1)
        val x = ((largura * s / 2f - quadro / 2f - dx) / s).roundToInt().coerceIn(0, largura - lado)
        val y = ((altura * s / 2f - quadro / 2f - dy) / s).roundToInt().coerceIn(0, altura - lado)
        return AreaRecorte(x, y, lado)
    }
}

/** Corta a área e reduz para no máximo [ladoFinal] px; devolve o JPEG que vai ao portal. */
fun recortarJpeg(imagem: Bitmap, area: AreaRecorte, ladoFinal: Int = 800, qualidade: Int = 90): ByteArray {
    val escala = min(1f, ladoFinal.toFloat() / area.lado)
    val m = Matrix().apply { postScale(escala, escala) }
    val cortada = Bitmap.createBitmap(imagem, area.x, area.y, area.lado, area.lado, m, true)
    return ByteArrayOutputStream().use { saida ->
        cortada.compress(Bitmap.CompressFormat.JPEG, qualidade, saida)
        if (cortada !== imagem) cortada.recycle()
        saida.toByteArray()
    }
}

/** Gira a imagem 90° no sentido horário. */
fun girar90(imagem: Bitmap): Bitmap =
    Bitmap.createBitmap(imagem, 0, 0, imagem.width, imagem.height, Matrix().apply { postRotate(90f) }, true)

/**
 * Tela do recorte da foto de perfil: a pessoa arrasta e aproxima (com dois dedos ou pela barra de zoom) até o rosto ficar
 * no círculo, pode girar, e confirma. Sai um JPEG quadrado (o portal e o Microsoft 365 mostram a foto num círculo).
 */
@Composable
fun TelaRecorteFoto(
    imagemInicial: ImageBitmap,
    enviando: Boolean,
    aoCancelar: () -> Unit,
    aoConfirmar: (ByteArray) -> Unit,
    zoomInicial: Float = 1f,
) {
    val c = CoresOee.atual
    var imagem by remember { mutableStateOf(imagemInicial) }
    var zoom by remember { mutableFloatStateOf(zoomInicial) }
    var dx by remember { mutableFloatStateOf(0f) }
    var dy by remember { mutableFloatStateOf(0f) }
    var quadroPx by remember { mutableFloatStateOf(0f) }

    fun ajustar(novoZoom: Float, novoDx: Float, novoDy: Float) {
        zoom = novoZoom.coerceIn(1f, CalculoRecorte.ZOOM_MAX)
        if (quadroPx > 0f) {
            val (x, y) = CalculoRecorte.limitar(imagem.width, imagem.height, quadroPx, zoom, novoDx, novoDy)
            dx = x
            dy = y
        }
    }

    Column(Modifier.fillMaxSize().background(c.fundoRecorte)) {
        Row(
            Modifier.fillMaxWidth().statusBarsPadding().padding(horizontal = 8.dp, vertical = 6.dp),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            TextButton(onClick = aoCancelar, enabled = !enviando) { Text("Cancelar", color = c.heroiTexto) }
            Text(
                "Ajustar foto",
                style = MaterialTheme.typography.titleMedium,
                color = c.heroiTexto,
                modifier = Modifier.weight(1f),
                textAlign = androidx.compose.ui.text.style.TextAlign.Center,
            )
            TextButton(
                onClick = {
                    imagem = girar90(imagem.asAndroidBitmap()).asImageBitmap()
                    ajustar(zoom, 0f, 0f)
                },
                enabled = !enviando,
            ) {
                Icon(painterResource(R.drawable.ic_girar), null, Modifier.size(20.dp), tint = c.heroiTexto)
                Spacer(Modifier.width(6.dp))
                Text("Girar", color = c.heroiTexto)
            }
        }

        BoxWithConstraints(Modifier.weight(1f).fillMaxWidth()) {
            val densidade = LocalDensity.current
            val margem = with(densidade) { 24.dp.toPx() }
            val larguraPx = constraints.maxWidth.toFloat()
            val alturaPx = constraints.maxHeight.toFloat()
            val quadro = min(larguraPx, alturaPx) - 2 * margem
            androidx.compose.runtime.SideEffect { quadroPx = quadro }
            val img = imagem
            Canvas(
                Modifier.fillMaxSize().pointerInput(img) {
                    detectTransformGestures { _, pan, z, _ -> ajustar(zoom * z, dx + pan.x, dy + pan.y) }
                },
            ) {
                val s = CalculoRecorte.escalaBase(img.width, img.height, quadro) * zoom
                val w = img.width * s
                val h = img.height * s
                val cx = size.width / 2f
                val cy = size.height / 2f
                drawImage(
                    img,
                    dstOffset = IntOffset((cx + dx - w / 2f).roundToInt(), (cy + dy - h / 2f).roundToInt()),
                    dstSize = IntSize(w.roundToInt(), h.roundToInt()),
                )
                // Escurece fora do círculo (a foto aparece redonda no portal, no app e no Teams).
                val raio = quadro / 2f
                val mascara = Path().apply {
                    fillType = PathFillType.EvenOdd
                    addRect(Rect(Offset.Zero, size))
                    addOval(Rect(Offset(cx - raio, cy - raio), Size(quadro, quadro)))
                }
                drawPath(mascara, c.mascaraRecorte)
                drawCircle(c.heroiTexto, raio, Offset(cx, cy), style = Stroke(width = 2.dp.toPx()))
                // Linhas de apoio (terços) dentro do quadro.
                val guia = c.heroiSuave.copy(alpha = .35f)
                for (i in 1..2) {
                    val x = cx - raio + quadro * i / 3f
                    val y = cy - raio + quadro * i / 3f
                    drawLine(guia, Offset(x, cy - raio), Offset(x, cy + raio), strokeWidth = 1.dp.toPx())
                    drawLine(guia, Offset(cx - raio, y), Offset(cx + raio, y), strokeWidth = 1.dp.toPx())
                }
            }
        }

        Column(
            Modifier.fillMaxWidth().navigationBarsPadding().padding(horizontal = 20.dp, vertical = 12.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            Text(
                "Arraste para posicionar e use dois dedos (ou a barra) para aproximar.",
                style = MaterialTheme.typography.bodyMedium,
                color = c.heroiSuave,
            )
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text("Zoom", style = MaterialTheme.typography.labelMedium, color = c.heroiSuave)
                Spacer(Modifier.width(12.dp))
                Slider(
                    value = zoom,
                    onValueChange = { ajustar(it, dx, dy) },
                    valueRange = 1f..CalculoRecorte.ZOOM_MAX,
                    enabled = !enviando,
                    modifier = Modifier.weight(1f),
                    colors = SliderDefaults.colors(
                        thumbColor = c.heroiTexto,
                        activeTrackColor = MaterialTheme.colorScheme.primary,
                        inactiveTrackColor = c.heroiSuave.copy(alpha = .3f),
                    ),
                )
                Spacer(Modifier.width(12.dp))
                Text("${(zoom * 100).roundToInt()}%", style = MaterialTheme.typography.labelMedium, color = c.heroiTexto)
            }
            BotaoPrincipal(
                texto = if (enviando) "Enviando…" else "Usar esta foto",
                aoTocar = {
                    if (quadroPx > 0f) {
                        val area = CalculoRecorte.area(imagem.width, imagem.height, quadroPx, zoom, dx, dy)
                        aoConfirmar(recortarJpeg(imagem.asAndroidBitmap(), area))
                    }
                },
                carregando = enviando,
            )
            OutlinedButton(
                onClick = aoCancelar,
                enabled = !enviando,
                modifier = Modifier.fillMaxWidth().height(48.dp),
                shape = MaterialTheme.shapes.medium,
            ) { Text("Escolher outra", color = c.heroiTexto) }
        }
    }
}
