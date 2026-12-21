package br.com.alumbra.oee.os

import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.widget.MediaController
import android.widget.VideoView
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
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
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.PlayArrow
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.produceState
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import br.com.alumbra.oee.api.ErroApi
import br.com.alumbra.oee.ui.Aviso
import br.com.alumbra.oee.ui.BarraTopo
import br.com.alumbra.oee.ui.BotaoPrincipal
import br.com.alumbra.oee.ui.Cartao
import br.com.alumbra.oee.ui.CoresOee
import br.com.alumbra.oee.ui.Selo
import br.com.alumbra.oee.ui.Situacao
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.io.File

/**
 * "Avaliar SS" (o mesmo passo do detalhe da SS no portal): o mantenedor vê a SS com as fotos e os vídeos da abertura,
 * pode alterar os campos que o portal deixa alterar (as mesmas regras da abertura, [EstadoAbrirSs]), escolhe quem mais
 * vai atender e APROVA — gerando a OS, com ele como principal — ou CANCELA (rejeita, com o motivo para o solicitante).
 */
@Composable
fun TelaAvaliarSs(
    repositorio: RepositorioOs,
    ssId: Int,
    aoVoltar: () -> Unit,
    aoAprovada: (osId: Int?, mensagem: String) -> Unit,
    aoCancelada: (String) -> Unit,
    aoPerderAcesso: (String) -> Unit,
) {
    val escopo = rememberCoroutineScope()
    var revisao by remember { mutableStateOf<RevisaoSs?>(null) }
    var estado by remember { mutableStateOf<EstadoAbrirSs?>(null) }
    var erro by remember { mutableStateOf<String?>(null) }
    var enviando by remember { mutableStateOf(false) }
    val marcados = remember { mutableStateListOf<Int>() }
    var observacao by remember { mutableStateOf("") }
    var pedirMotivo by remember { mutableStateOf(false) }
    var salvo by remember { mutableStateOf<String?>(null) }

    LaunchedEffect(ssId) {
        try {
            val r = repositorio.revisao(ssId)
            estado = EstadoAbrirSs(r.form).apply { carregar(r.campos, r.ss.maquina) }
            marcados.clear()
            r.meuMantenedorId?.let { marcados.add(it) }
            revisao = r
        } catch (e: ErroApi) {
            if (e.semAcesso) aoPerderAcesso(e.message ?: "") else erro = e.message
        }
    }

    Column(Modifier.fillMaxSize().background(MaterialTheme.colorScheme.background)) {
        BarraTopo(revisao?.let { "Avaliar SS ${it.ss.numero}" } ?: "Avaliar SS", "Aprovar gera a OS · cancelar devolve ao solicitante", aoVoltar)
        val r = revisao
        val e = estado
        if (r == null || e == null) {
            Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                if (erro != null) Aviso(erro!!, Situacao.ERRO, Modifier.padding(16.dp)) else CircularProgressIndicator()
            }
            return
        }
        ConteudoAvaliarSs(
            r, e, marcados, observacao, { observacao = it.take(1000) }, erro, enviando,
            imagemDe = { repositorio.imagemAnexo(it) },
            baixarVideo = { a, destino -> repositorio.baixarAnexo(a.id, destino) },
            fotoDe = { repositorio.foto(it) },
            aoAprovar = {
                e.mostrarFaltas = true
                if (e.faltas().isEmpty()) {
                    escopo.launch {
                        enviando = true
                        erro = null
                        try {
                            // Só os marcados que são da área escolhida (trocar a área tira os da área antiga).
                            val daArea = r.mantenedores.filter { it.areas.isEmpty() || e.area?.id in it.areas }.map { it.id }.toSet()
                            val (msg, os) = repositorio.aprovar(ssId, e.campos(), marcados.filter { it in daArea }, observacao)
                            aoAprovada(os?.id, msg)
                        } catch (x: ErroApi) {
                            if (x.semAcesso) aoPerderAcesso(x.message ?: "") else erro = x.message
                        } finally {
                            enviando = false
                        }
                    }
                }
            },
            aoCancelar = { pedirMotivo = true },
            aoSalvar = {
                e.mostrarFaltas = true
                if (e.faltas().isEmpty()) {
                    escopo.launch {
                        enviando = true
                        erro = null
                        salvo = null
                        try {
                            // A SS continua pendente: a tela fica aberta com a confirmação (como o "Só salvar" do portal).
                            salvo = repositorio.salvarRevisao(ssId, e.campos())
                        } catch (x: ErroApi) {
                            if (x.semAcesso) aoPerderAcesso(x.message ?: "") else erro = x.message
                        } finally {
                            enviando = false
                        }
                    }
                }
            },
            salvo = salvo,
        )
    }

    if (pedirMotivo) {
        var motivo by remember { mutableStateOf("") }
        AlertDialog(
            onDismissRequest = { if (!enviando) pedirMotivo = false },
            title = { Text("Cancelar esta SS") },
            text = {
                Column {
                    Text("A SS é rejeitada e o motivo vai para o solicitante (como \"Rejeitar\" no portal).",
                        style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    OutlinedTextField(motivo, { motivo = it.take(500) }, label = { Text("Motivo (obrigatório)") },
                        modifier = Modifier.fillMaxWidth().padding(top = 10.dp), minLines = 3)
                }
            },
            confirmButton = {
                TextButton(enabled = motivo.isNotBlank() && !enviando, onClick = {
                    escopo.launch {
                        enviando = true
                        try {
                            repositorio.rejeitar(ssId, motivo.trim())
                            pedirMotivo = false
                            aoCancelada("SS ${revisao?.ss?.numero.orEmpty()} cancelada: o solicitante vê o motivo.")
                        } catch (x: ErroApi) {
                            pedirMotivo = false
                            if (x.semAcesso) aoPerderAcesso(x.message ?: "") else erro = x.message
                        } finally {
                            enviando = false
                        }
                    }
                }) { Text("Cancelar SS", color = CoresOee.atual.erro) }
            },
            dismissButton = { TextButton(onClick = { pedirMotivo = false }, enabled = !enviando) { Text("Voltar") } },
        )
    }
}

/** O conteúdo da tela (sem rede: recebe os dados e as ações), separado para as capturas de tela dos testes. */
@OptIn(ExperimentalLayoutApi::class)
@Composable
fun ConteudoAvaliarSs(
    r: RevisaoSs,
    e: EstadoAbrirSs,
    marcados: MutableList<Int>,
    observacao: String,
    aoObservacao: (String) -> Unit,
    erro: String?,
    enviando: Boolean,
    imagemDe: suspend (Int) -> ByteArray?,
    baixarVideo: suspend (AnexoRemoto, File) -> Unit,
    fotoDe: (suspend (Int) -> ByteArray?)?,
    aoAprovar: () -> Unit,
    aoCancelar: () -> Unit,
    /** "Só salvar as alterações" (0.32.0): grava a revisão sem aprovar, como no portal. null = sem o botão. */
    aoSalvar: (() -> Unit)? = null,
    /** Confirmação do "Só salvar" (a tela continua aberta). */
    salvo: String? = null,
) {
    var aberto by remember { mutableStateOf<AnexoRemoto?>(null) }
    ConteudoAbrirSs(
        e,
        erro = erro,
        enviando = enviando,
        progresso = null,
        processando = null,
        fotoDe = fotoDe,
        buscarSolicitantes = { emptyList() },
        aoTirarFoto = {},
        aoGravarVideo = {},
        aoGaleria = {},
        aoEnviar = aoAprovar,
        solicitanteFixo = true,
        cabecalho = {
            Cartao {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text("SS ${r.ss.numero}", style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant,
                        modifier = Modifier.weight(1f))
                    Selo(r.ss.statusRotulo, if (r.pendente) Situacao.ALERTA else Situacao.NEUTRA)
                }
                Text(r.ss.titulo, style = MaterialTheme.typography.titleLarge)
                Text(listOfNotNull(r.ss.solicitante?.let { "Aberta por $it" }, r.ss.abertaEm).joinToString(" · "),
                    style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                if (r.pendente) {
                    Spacer(Modifier.height(6.dp))
                    Text("Confira e, se precisar, corrija os campos abaixo antes de aprovar (as mudanças ficam no histórico).",
                        style = MaterialTheme.typography.bodyMedium)
                }
            }
            if (!r.pendente) Aviso("Esta SS já foi analisada (${r.ss.statusRotulo.lowercase()}).", Situacao.ALERTA)
        },
        secaoAnexos = {
            Etapa(5, "Fotos e vídeos da SS") {
                if (r.anexos.isEmpty()) {
                    Text("A SS foi aberta sem fotos nem vídeos.", color = MaterialTheme.colorScheme.onSurfaceVariant)
                } else {
                    Text("Toque para ver em tela cheia. Ao aprovar, eles vão para as interações da OS.",
                        style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        r.anexos.forEach { a -> MiniaturaRemota(a, imagemDe) { aberto = a } }
                    }
                }
            }
        },
        rodape = {
            if (r.pendente) {
                Etapa(6, "Aprovação") {
                    Text("Quem vai atender", style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        // Só os mantenedores da área escolhida acima (portal antigo, sem as áreas: todos).
                        r.mantenedores.filter { it.eu || it.areas.isEmpty() || e.area?.id in it.areas }.sortedByDescending { it.eu }.forEach { m ->
                            val marcado = m.eu || m.id in marcados
                            Chip(if (m.eu) "${m.nome} (você, principal)" else m.nome, marcado) {
                                if (!m.eu) { if (m.id in marcados) marcados.remove(m.id) else marcados.add(m.id) }
                            }
                        }
                    }
                    if (r.meuMantenedorId == null) {
                        Text("Seu login não está ligado a um mantenedor: escolha quem vai atender (ou defina depois no portal).",
                            style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                    OutlinedTextField(observacao, aoObservacao, label = { Text("Observação (opcional)") }, minLines = 2,
                        modifier = Modifier.fillMaxWidth())
                }
                salvo?.let { Aviso(it, Situacao.OK) }
                BotaoPrincipal("Aprovar e gerar a OS", aoAprovar, carregando = enviando)
                // Grava as alterações dos campos sem aprovar (a SS continua aguardando), igual ao portal.
                if (aoSalvar != null) {
                    OutlinedButton(
                        onClick = aoSalvar,
                        enabled = !enviando,
                        modifier = Modifier.fillMaxWidth().height(52.dp),
                        shape = MaterialTheme.shapes.medium,
                    ) { Text("Só salvar as alterações", fontWeight = FontWeight.SemiBold) }
                }
                OutlinedButton(
                    onClick = aoCancelar,
                    enabled = !enviando,
                    modifier = Modifier.fillMaxWidth().height(52.dp),
                    shape = MaterialTheme.shapes.medium,
                    colors = ButtonDefaults.outlinedButtonColors(contentColor = CoresOee.atual.erro),
                ) { Text("Cancelar SS", fontWeight = FontWeight.SemiBold) }
            }
        },
    )
    // Tela cheia com as outras fotos/vídeos da SS (deslizar para o lado; foto com zoom).
    aberto?.let { a -> GaleriaTelaCheia(r.anexos, r.anexos.indexOf(a).coerceAtLeast(0), imagemDe, baixarVideo) { aberto = null } }
}

/** Miniatura de uma foto (baixada do portal) ou ficha de vídeo. */
@Composable
internal fun MiniaturaRemota(a: AnexoRemoto, imagemDe: suspend (Int) -> ByteArray?, aoTocar: () -> Unit) {
    val imagem by produceState<Bitmap?>(null, a.id) {
        if (!a.video) value = imagemDe(a.id)?.let { b -> withContext(Dispatchers.Default) { reduzida(b, 256) } }
    }
    Box(
        Modifier.size(104.dp).clip(MaterialTheme.shapes.medium).background(MaterialTheme.colorScheme.surfaceVariant)
            .border(1.dp, MaterialTheme.colorScheme.outlineVariant, MaterialTheme.shapes.medium).clickable(onClick = aoTocar),
        contentAlignment = Alignment.Center,
    ) {
        if (a.video) {
            Box(Modifier.size(44.dp).clip(CircleShape).background(MaterialTheme.colorScheme.primary), contentAlignment = Alignment.Center) {
                Icon(Icons.Filled.PlayArrow, "Vídeo", tint = MaterialTheme.colorScheme.onPrimary)
            }
        } else {
            imagem?.let { Image(it.asImageBitmap(), a.nome, contentScale = ContentScale.Crop, modifier = Modifier.fillMaxSize()) }
                ?: CircularProgressIndicator(Modifier.size(22.dp), strokeWidth = 2.dp)
        }
        Text(
            if (a.video) "vídeo · ${a.tamanhoTexto}" else a.tamanhoTexto,
            style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.surface,
            modifier = Modifier.align(Alignment.BottomEnd).padding(4.dp).clip(MaterialTheme.shapes.small)
                .background(MaterialTheme.colorScheme.scrim.copy(alpha = .6f)).padding(horizontal = 4.dp),
        )
    }
}
