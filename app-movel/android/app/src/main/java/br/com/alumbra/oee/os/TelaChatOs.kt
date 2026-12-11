package br.com.alumbra.oee.os

import android.Manifest
import android.net.Uri
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Add
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.DropdownMenu
import androidx.compose.material3.DropdownMenuItem
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.InputChip
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import br.com.alumbra.oee.api.ErroApi
import br.com.alumbra.oee.ui.Aviso
import br.com.alumbra.oee.ui.BarraTopo
import br.com.alumbra.oee.ui.BotaoPrincipal
import br.com.alumbra.oee.ui.CoresOee
import br.com.alumbra.oee.ui.Situacao
import kotlinx.coroutines.launch
import java.io.File

/**
 * "Ver chat" da OS (0.25.0+): "Interações e histórico", a MESMA conversa da tela da OS no portal (mensagens e
 * histórico em ordem, com nome, data e anexos) e um campo para escrever e anexar fotos/vídeos (câmera ou galeria).
 * O que é enviado aqui aparece no portal e vice-versa (POST os/ordens/{id}/conversa = InteracaoController::registrar).
 */
@Composable
fun TelaChatOs(repositorio: RepositorioOs, osId: Int, numero: String?, aoVoltar: () -> Unit, aoPerderAcesso: (String) -> Unit) {
    val ctx = LocalContext.current
    val escopo = rememberCoroutineScope()
    var conversa by remember { mutableStateOf<ConversaOs?>(null) }
    var erro by remember { mutableStateOf<String?>(null) }
    var texto by remember { mutableStateOf("") }
    val anexos = remember { mutableStateListOf<AnexoSs>() }
    var enviando by remember { mutableStateOf(false) }
    var processando by remember { mutableStateOf<String?>(null) }
    var recarregar by remember { mutableIntStateOf(0) }
    var menuAnexo by remember { mutableStateOf(false) }
    var pendente by remember { mutableStateOf<File?>(null) }
    var depoisDaPermissao by remember { mutableStateOf<(() -> Unit)?>(null) }
    var galeria by remember { mutableStateOf<Pair<List<AnexoRemoto>, Int>?>(null) }
    val lista = rememberLazyListState()

    suspend fun <T> tentar(bloco: suspend () -> T): T? = try {
        bloco().also { erro = null }
    } catch (e: ErroApi) {
        if (e.semAcesso) aoPerderAcesso(e.message ?: "") else erro = e.message
        null
    }
    LaunchedEffect(osId, recarregar) { tentar { repositorio.conversa(osId) }?.let { conversa = it } }
    LaunchedEffect(conversa?.itens?.size) { conversa?.itens?.size?.takeIf { it > 0 }?.let { lista.scrollToItem(it - 1) } }

    fun acrescentar(rotulo: String, ler: suspend () -> List<AnexoSs?>) {
        escopo.launch {
            processando = rotulo
            val max = conversa?.maxAnexos ?: 5
            val novos = ler().filterNotNull()
            val cabem = (max - anexos.size).coerceAtLeast(0)
            anexos.addAll(novos.take(cabem))
            novos.drop(cabem).forEach { it.arquivo.delete() }
            erro = if (novos.size > cabem) "Até $max arquivos por mensagem." else if (novos.isEmpty()) "Não foi possível ler o arquivo." else null
            processando = null
        }
    }
    val tirarFoto = rememberLauncherForActivityResult(ActivityResultContracts.TakePicture()) { ok ->
        val arquivo = pendente ?: return@rememberLauncherForActivityResult
        pendente = null
        if (ok) acrescentar("Preparando a foto…") { listOf(MidiaSs.foto(ctx, Uri.fromFile(arquivo)).also { arquivo.delete() }) } else arquivo.delete()
    }
    val escolher = rememberLauncherForActivityResult(ActivityResultContracts.PickMultipleVisualMedia(5)) { uris ->
        if (uris.isNotEmpty()) {
            acrescentar("Preparando…") {
                uris.map { u -> if (ctx.contentResolver.getType(u)?.startsWith("video/") == true) MidiaSs.video(ctx, u) else MidiaSs.foto(ctx, u) }
            }
        }
    }
    val pedirCamera = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { ok ->
        if (ok) depoisDaPermissao?.invoke() else erro = "Sem permissão para usar a câmera."
        depoisDaPermissao = null
    }

    Column(Modifier.fillMaxSize().background(MaterialTheme.colorScheme.background).imePadding()) {
        BarraTopo("Interações e histórico", numero?.let { "OS $it" }, aoVoltar) {
            IconButton(onClick = { recarregar++ }) { Icon(Icons.Filled.Refresh, "Atualizar", tint = CoresOee.atual.heroiTexto) }
        }
        val c = conversa
        if (c == null) {
            Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                if (erro != null) Aviso(erro!!, Situacao.ERRO, Modifier.padding(16.dp)) else CircularProgressIndicator()
            }
            return@Column
        }
        LazyColumn(Modifier.weight(1f), state = lista, contentPadding = PaddingValues(12.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            if (c.itens.isEmpty()) item { Text("Nenhuma interação ainda. Escreva a primeira mensagem.", color = MaterialTheme.colorScheme.onSurfaceVariant) }
            items(c.itens, key = { "${it.tipo}${it.id}" }) { i ->
                if (i.tipo == "mensagem") Mensagem(i, { id -> repositorio.imagemInteracao(id) }) { idx -> galeria = i.anexos to idx }
                else Evento(i)
            }
        }
        erro?.let { Aviso(it, Situacao.ERRO, Modifier.padding(horizontal = 12.dp)) }
        if (c.podeEscrever) {
            Surface(tonalElevation = 2.dp) {
                Column(Modifier.fillMaxWidth().padding(10.dp).navigationBarsPadding(), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    if (anexos.isNotEmpty() || processando != null) {
                        @OptIn(ExperimentalLayoutApi::class)
                        FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                            anexos.forEach { a ->
                                InputChip(selected = false, onClick = { anexos.remove(a); a.arquivo.delete() },
                                    label = { Text((if (a.video) "Vídeo · " else "Foto · ") + a.nome.takeLast(18), maxLines = 1) },
                                    trailingIcon = { Icon(Icons.Filled.Close, "Tirar", Modifier.size(16.dp)) })
                            }
                            processando?.let { Text(it, style = MaterialTheme.typography.bodySmall) }
                        }
                    }
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Box {
                            IconButton(onClick = { menuAnexo = true }, enabled = !enviando && anexos.size < c.maxAnexos) { Icon(Icons.Filled.Add, "Anexar foto ou vídeo") }
                            DropdownMenu(menuAnexo, { menuAnexo = false }) {
                                DropdownMenuItem(text = { Text("Tirar foto (câmera)") }, onClick = {
                                    menuAnexo = false
                                    val abrir = {
                                        val (arquivo, uri) = MidiaSs.novoArquivo(ctx, "jpg")
                                        pendente = arquivo
                                        runCatching { tirarFoto.launch(uri) }.onFailure { erro = "Nenhum app de câmera encontrado." }
                                    }
                                    if (precisaPermissaoCamera(ctx)) { depoisDaPermissao = { abrir() }; pedirCamera.launch(Manifest.permission.CAMERA) } else abrir()
                                })
                                DropdownMenuItem(text = { Text("Escolher da galeria") }, onClick = {
                                    menuAnexo = false
                                    escolher.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageAndVideo))
                                })
                            }
                        }
                        OutlinedTextField(texto, { texto = it.take(4000) }, placeholder = { Text("Escreva uma mensagem…") },
                            modifier = Modifier.weight(1f), maxLines = 4)
                    }
                    BotaoPrincipal(
                        texto = "Enviar",
                        aoTocar = {
                            escopo.launch {
                                enviando = true
                                tentar { repositorio.enviarMensagem(osId, texto.trim(), anexos.toList()) }?.let {
                                    conversa = it
                                    texto = ""
                                    anexos.forEach { a -> a.arquivo.delete() }
                                    anexos.clear()
                                }
                                enviando = false
                            }
                        },
                        habilitado = !enviando && processando == null && (texto.isNotBlank() || anexos.isNotEmpty()),
                        carregando = enviando,
                    )
                }
            }
        } else {
            Aviso("Esta OS está fechada: a conversa fica só para leitura.", Situacao.NEUTRA, Modifier.padding(12.dp).navigationBarsPadding())
        }
    }
    galeria?.let { (itens, idx) ->
        GaleriaTelaCheia(itens, idx, { id -> repositorio.imagemInteracao(id) }, { a, destino -> repositorio.baixarInteracao(a.id, destino) }) { galeria = null }
    }
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
private fun Mensagem(i: ItemConversa, imagemDe: suspend (Int) -> ByteArray?, aoAbrirAnexo: (Int) -> Unit) {
    Row(Modifier.fillMaxWidth(), horizontalArrangement = if (i.minha) Arrangement.End else Arrangement.Start) {
        Surface(
            color = if (i.minha) MaterialTheme.colorScheme.primaryContainer else MaterialTheme.colorScheme.surfaceVariant,
            shape = MaterialTheme.shapes.medium, modifier = Modifier.widthIn(max = 320.dp),
        ) {
            Column(Modifier.padding(10.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                Text("${i.autor} · ${i.quando.orEmpty()}", style = MaterialTheme.typography.labelSmall, fontWeight = FontWeight.SemiBold)
                if (!i.texto.isNullOrBlank()) Text(i.texto, style = MaterialTheme.typography.bodyMedium)
                if (i.anexos.isNotEmpty()) {
                    FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        i.anexos.forEachIndexed { idx, a ->
                            // Fotos e vídeos abrem na galeria; outros arquivos (PDF, planilha…) só no portal.
                            if (a.video || a.mime.startsWith("image/")) MiniaturaRemota(a, imagemDe) { aoAbrirAnexo(idx) }
                            else Text("📎 ${a.nome} (abrir no portal)", style = MaterialTheme.typography.bodySmall)
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun Evento(i: ItemConversa) {
    Column(Modifier.fillMaxWidth().padding(horizontal = 8.dp), horizontalAlignment = Alignment.CenterHorizontally) {
        Text("Histórico · ${i.acao.orEmpty()}" + (i.status?.let { " ($it)" } ?: ""), style = MaterialTheme.typography.labelMedium,
            color = MaterialTheme.colorScheme.onSurfaceVariant, fontWeight = FontWeight.SemiBold)
        Text("${i.autor} · ${i.quando.orEmpty()}", style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        if (!i.texto.isNullOrBlank()) Text(i.texto, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
    }
}
