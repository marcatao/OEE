package br.com.alumbra.oee.inicio

import androidx.compose.foundation.Canvas
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.gestures.detectTransformGestures
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.material.icons.filled.Close
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import br.com.alumbra.oee.ui.CoresOee
import br.com.alumbra.oee.ui.Situacao
import br.com.alumbra.oee.ui.corDa
import java.text.NumberFormat
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale
import java.util.TimeZone

private val ptBr = Locale("pt", "BR")

/** Imagem do portal: aparece na hora se já está na memória; senão baixa e mostra [semImagem] enquanto isso. */
@Composable
fun ImagemRemota(
    chave: String?,
    fonte: FonteImagens?,
    modifier: Modifier = Modifier,
    descricao: String? = null,
    escala: ContentScale = ContentScale.Crop,
    semImagem: @Composable () -> Unit = { Box(Modifier.fillMaxSize().background(MaterialTheme.colorScheme.surfaceVariant)) },
    /** Altura pela proporção da própria imagem (até carregar, 4:3). */
    alturaNatural: Boolean = false,
) {
    var imagem by remember(chave) { mutableStateOf(chave?.let { fonte?.emMemoria(it) }) }
    LaunchedEffect(chave) {
        if (imagem == null && chave != null && fonte != null) imagem = runCatching { fonte.carregar(chave) }.getOrNull()
    }
    val proporcao = imagem?.let { (it.width.toFloat() / it.height).coerceIn(0.5f, 3f) } ?: (4f / 3f)
    Box(if (alturaNatural) modifier.aspectRatio(proporcao) else modifier, contentAlignment = Alignment.Center) {
        val img = imagem
        if (img != null) Image(img, descricao, contentScale = escala, modifier = Modifier.fillMaxSize()) else semImagem()
    }
}

/** Foto da pessoa (ou as iniciais num círculo verde). */
@Composable
fun AvatarPessoa(
    nome: String,
    chaveFoto: String?,
    fonte: FonteImagens?,
    tamanho: Dp,
    modifier: Modifier = Modifier,
    contorno: Color? = null,
) {
    val borda = if (contorno != null) Modifier.border(2.dp, contorno, CircleShape) else Modifier
    ImagemRemota(
        chave = chaveFoto,
        fonte = fonte,
        modifier = modifier.size(tamanho).clip(CircleShape).then(borda),
        descricao = "Foto de $nome",
        semImagem = {
            Box(Modifier.fillMaxSize().background(MaterialTheme.colorScheme.primaryContainer), contentAlignment = Alignment.Center) {
                Text(
                    iniciais(nome),
                    style = if (tamanho >= 72.dp) MaterialTheme.typography.headlineMedium else MaterialTheme.typography.titleSmall,
                    color = MaterialTheme.colorScheme.onPrimaryContainer,
                )
            }
        },
    )
}

/** Situação do OEE pelas faixas do portal (Formato::nivel): ≥ 85% bom, ≥ 60% médio, abaixo ruim. */
fun situacaoOee(pct: Double?): Situacao = when {
    pct == null -> Situacao.NEUTRA
    pct >= 85 -> Situacao.OK
    pct >= 60 -> Situacao.ALERTA
    else -> Situacao.ERRO
}

/** Medidor em anel (270°) com o valor no meio. */
@Composable
fun MedidorAnel(pct: Double?, rotulo: String, tamanho: Dp = 120.dp) {
    val (cor, _) = corDa(situacaoOee(pct))
    val trilha = MaterialTheme.colorScheme.surfaceVariant
    Box(Modifier.size(tamanho), contentAlignment = Alignment.Center) {
        Canvas(Modifier.fillMaxSize().padding(6.dp)) {
            val traco = Stroke(width = size.minDimension * 0.11f, cap = StrokeCap.Round)
            drawArc(trilha, startAngle = 135f, sweepAngle = 270f, useCenter = false, style = traco)
            val v = ((pct ?: 0.0) / 100.0).coerceIn(0.0, 1.0).toFloat()
            if (v > 0f) drawArc(cor, startAngle = 135f, sweepAngle = 270f * v, useCenter = false, style = traco)
        }
        Column(horizontalAlignment = Alignment.CenterHorizontally) {
            Text(pct?.let { pctTexto(it) } ?: "—", style = MaterialTheme.typography.headlineSmall, color = MaterialTheme.colorScheme.onSurface)
            Text(rotulo, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

/** Barra horizontal de um indicador (disponibilidade, performance, qualidade). */
@Composable
fun BarraIndicador(rotulo: String, pct: Double?, modifier: Modifier = Modifier) {
    val (cor, _) = corDa(situacaoOee(pct))
    Column(modifier) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text(rotulo, style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.weight(1f))
            Text(pct?.let { pctTexto(it) } ?: "—", style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.onSurface)
        }
        Spacer(Modifier.height(4.dp))
        Box(Modifier.fillMaxWidth().height(8.dp).clip(CircleShape).background(MaterialTheme.colorScheme.surfaceVariant)) {
            val v = ((pct ?: 0.0) / 100.0).coerceIn(0.0, 1.0).toFloat()
            if (v > 0f) Box(Modifier.fillMaxWidth(v).height(8.dp).clip(CircleShape).background(cor))
        }
    }
}

/** Número grande com o rótulo embaixo (ou ao lado, com [lado]) — painéis de resumo. */
@Composable
fun NumeroResumo(valor: String, rotulo: String, situacao: Situacao, modifier: Modifier = Modifier, lado: Boolean = false) {
    val (cor, fundo) = corDa(situacao)
    val base = modifier.clip(MaterialTheme.shapes.medium).background(fundo).padding(horizontal = 12.dp, vertical = 10.dp)
    if (lado) {
        Row(base, verticalAlignment = Alignment.CenterVertically) {
            Text(valor, style = MaterialTheme.typography.headlineSmall, color = cor, maxLines = 1)
            Spacer(Modifier.width(10.dp))
            Text(rotulo, style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant, maxLines = 2,
                overflow = TextOverflow.Ellipsis)
        }
    } else {
        Column(base, verticalArrangement = Arrangement.spacedBy(2.dp)) {
            Text(valor, style = MaterialTheme.typography.headlineSmall, color = cor, maxLines = 1)
            Text(rotulo, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant, maxLines = 2,
                overflow = TextOverflow.Ellipsis)
        }
    }
}

/** Cabeçalho de um painel do início: título, detalhe e uma ação à direita ("Ver todas"). */
@Composable
fun CabecalhoPainel(titulo: String, detalhe: String? = null, acao: (@Composable () -> Unit)? = null) {
    Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
        Box(Modifier.width(4.dp).height(if (detalhe != null) 34.dp else 20.dp).clip(CircleShape).background(MaterialTheme.colorScheme.primary))
        Spacer(Modifier.width(10.dp))
        Column(Modifier.weight(1f)) {
            Text(titulo, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
            if (detalhe != null) {
                Text(detalhe, style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant,
                    maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
        }
        acao?.invoke()
    }
}

/** Selo azul de informação (ex.: "Fixada"). */
@Composable
fun SeloInfo(texto: String, modifier: Modifier = Modifier) {
    val c = CoresOee.atual
    Text(
        texto,
        style = MaterialTheme.typography.labelSmall,
        color = c.info,
        modifier = modifier.clip(CircleShape).background(c.infoSuave).padding(horizontal = 8.dp, vertical = 3.dp),
    )
}

fun iniciais(nome: String): String =
    nome.trim().split(Regex("\\s+")).filter { it.isNotEmpty() }.let { partes ->
        when {
            partes.isEmpty() -> "?"
            partes.size == 1 -> partes[0].take(2)
            else -> "${partes.first().first()}${partes.last().first()}"
        }
    }.uppercase()

/** 72,4% */
fun pctTexto(v: Double): String = NumberFormat.getNumberInstance(ptBr).apply { maximumFractionDigits = 1; minimumFractionDigits = 0 }.format(v) + "%"

/** 4.320 */
fun inteiroTexto(v: Int): String = NumberFormat.getIntegerInstance(ptBr).format(v)

/** "agora", "há 5 min", "há 3 h", "ontem" ou "07/12". */
fun tempoRelativo(momento: Long?, agora: Long): String {
    if (momento == null) return ""
    val minutos = (agora - momento) / 60_000
    return when {
        minutos < 1 -> "agora"
        minutos < 60 -> "há $minutos min"
        minutos < 24 * 60 -> "há ${minutos / 60} h"
        minutos < 48 * 60 -> "ontem"
        minutos < 7 * 24 * 60 -> "há ${minutos / (24 * 60)} dias"
        else -> SimpleDateFormat("dd/MM/yyyy", ptBr).apply { timeZone = TimeZone.getTimeZone("America/Sao_Paulo") }.format(Date(momento))
    }
}

/** "16:30" no fuso da fábrica. */
fun horaLocal(momento: Long): String =
    SimpleDateFormat("HH:mm", ptBr).apply { timeZone = TimeZone.getTimeZone("America/Sao_Paulo") }.format(Date(momento))

/** Tela inteira escura para ver uma imagem (cardápio, imagem do Integra). */
@Composable
fun ImagemTelaCheia(imagem: ImageBitmap?, descricao: String, aoFechar: () -> Unit) {
    androidx.compose.ui.window.Dialog(
        onDismissRequest = aoFechar,
        properties = androidx.compose.ui.window.DialogProperties(usePlatformDefaultWidth = false),
    ) {
        var zoom by remember { mutableStateOf(1f) }
        var deslocamento by remember { mutableStateOf(androidx.compose.ui.geometry.Offset.Zero) }
        Box(
            Modifier.fillMaxSize().background(CoresOee.atual.fundoRecorte)
                .pointerInputZoom { z, d ->
                    zoom = (zoom * z).coerceIn(1f, 5f)
                    deslocamento = if (zoom == 1f) androidx.compose.ui.geometry.Offset.Zero else deslocamento + d
                },
            contentAlignment = Alignment.Center,
        ) {
            if (imagem != null) {
                Image(
                    imagem, descricao, contentScale = ContentScale.Fit,
                    modifier = Modifier.fillMaxSize().transformado(zoom, deslocamento),
                )
            }
            androidx.compose.material3.IconButton(
                onClick = aoFechar,
                modifier = Modifier.align(Alignment.TopEnd).padding(12.dp).clip(CircleShape).background(CoresOee.atual.mascaraRecorte),
            ) {
                androidx.compose.material3.Icon(androidx.compose.material.icons.Icons.Filled.Close, "Fechar", tint = CoresOee.atual.heroiTexto)
            }
        }
    }
}

private fun Modifier.pointerInputZoom(aoMudar: (Float, androidx.compose.ui.geometry.Offset) -> Unit): Modifier =
    this.then(
        Modifier.pointerInput(Unit) {
            detectTransformGestures { _, pan, z, _ -> aoMudar(z, pan) }
        },
    )

private fun Modifier.transformado(zoom: Float, d: androidx.compose.ui.geometry.Offset): Modifier =
    this.then(Modifier.graphicsLayer { scaleX = zoom; scaleY = zoom; translationX = d.x; translationY = d.y })
