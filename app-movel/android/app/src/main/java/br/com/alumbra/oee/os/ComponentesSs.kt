package br.com.alumbra.oee.os

import android.graphics.BitmapFactory
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.ArrowDropDown
import androidx.compose.material.icons.filled.Check
import androidx.compose.material.icons.filled.Lock
import androidx.compose.material.icons.filled.Search
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.produceState
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.focus.FocusRequester
import androidx.compose.ui.focus.focusRequester
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import br.com.alumbra.oee.ui.BarraTopo
import br.com.alumbra.oee.ui.CoresOee
import kotlinx.coroutines.delay
import java.text.Normalizer

/** Item de uma lista com busca: o que aparece (título, subtítulo, pessoa com foto) e o texto onde se busca. */
data class ItemBusca(
    val id: String,
    val titulo: String,
    val subtitulo: String? = null,
    val pessoa: PessoaApp? = null,
    val busca: String = listOfNotNull(titulo, subtitulo).joinToString(" "),
)

/** Sem acento e em minúsculas, para buscar "manutencao" e achar "Manutenção". */
fun semAcento(texto: String): String =
    Normalizer.normalize(texto, Normalizer.Form.NFD).replace(Regex("\\p{Mn}+"), "").lowercase()

/** Cada palavra digitada em qualquer parte do texto (como a lista com busca do portal). */
fun combina(item: ItemBusca, termo: String): Boolean {
    val alvo = semAcento(item.busca)
    return semAcento(termo).split(Regex("\\s+")).filter { it.isNotBlank() }.all { alvo.contains(it) }
}

/**
 * Campo do formulário que abre uma lista com busca (o "combo com busca" do portal): rótulo, valor escolhido (ou o
 * texto de ajuda), aviso em vermelho quando falta, e travado (cadeado) quando o valor vem de outro cadastro.
 */
@Composable
fun CampoEscolha(
    rotulo: String,
    valor: String?,
    aoTocar: () -> Unit,
    modifier: Modifier = Modifier,
    detalhe: String? = null,
    vazio: String = "Toque para escolher",
    obrigatorio: Boolean = false,
    erro: String? = null,
    travado: Boolean = false,
    inicio: (@Composable () -> Unit)? = null,
) {
    val c = CoresOee.atual
    val corBorda = when {
        erro != null -> c.erro
        valor != null -> MaterialTheme.colorScheme.primary
        else -> MaterialTheme.colorScheme.outline
    }
    Column(modifier.fillMaxWidth()) {
        Text(
            rotulo + if (obrigatorio) " *" else "",
            style = MaterialTheme.typography.labelLarge,
            color = MaterialTheme.colorScheme.onSurfaceVariant,
            modifier = Modifier.padding(bottom = 6.dp),
        )
        Row(
            Modifier
                .fillMaxWidth()
                .heightIn(min = 56.dp)
                .clip(MaterialTheme.shapes.medium)
                .background(if (travado) MaterialTheme.colorScheme.surfaceVariant else MaterialTheme.colorScheme.surface)
                .border(if (erro != null || valor != null) 2.dp else 1.dp, corBorda, MaterialTheme.shapes.medium)
                .clickable(enabled = !travado, onClick = aoTocar)
                .padding(horizontal = 14.dp, vertical = 10.dp),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            if (inicio != null) {
                inicio()
                Spacer(Modifier.width(12.dp))
            }
            Column(Modifier.weight(1f)) {
                Text(
                    valor ?: vazio,
                    style = MaterialTheme.typography.bodyLarge,
                    fontWeight = if (valor != null) FontWeight.Medium else FontWeight.Normal,
                    color = if (valor != null) MaterialTheme.colorScheme.onSurface else MaterialTheme.colorScheme.onSurfaceVariant,
                    maxLines = 2,
                    overflow = TextOverflow.Ellipsis,
                )
                if (detalhe != null) {
                    Text(detalhe, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                        maxLines = 1, overflow = TextOverflow.Ellipsis)
                }
            }
            Icon(
                if (travado) Icons.Filled.Lock else Icons.Filled.ArrowDropDown,
                contentDescription = if (travado) "Travado" else "Abrir lista",
                tint = MaterialTheme.colorScheme.onSurfaceVariant,
            )
        }
        if (erro != null) {
            Text(erro, style = MaterialTheme.typography.bodyMedium, color = c.erro, fontWeight = FontWeight.SemiBold,
                modifier = Modifier.padding(top = 4.dp, start = 4.dp))
        }
    }
}

/**
 * Lista com busca em tela cheia (no celular é mais fácil que um menu): campo de busca já focado, lista filtrada por
 * cada palavra digitada e, opcionalmente, uma primeira opção "vazia" (ex.: "Sem máquina"). Com [buscaRemota], a lista
 * vem do portal enquanto se digita (ex.: solicitantes).
 */
@Composable
fun SeletorBusca(
    titulo: String,
    itens: List<ItemBusca>,
    escolhido: String?,
    aoEscolher: (ItemBusca?) -> Unit,
    aoFechar: () -> Unit,
    opcaoVazia: String? = null,
    dica: String = "Buscar por código ou nome…",
    buscaRemota: (suspend (String) -> List<ItemBusca>)? = null,
    fotoDe: (suspend (Int) -> ByteArray?)? = null,
) {
    var termo by remember { mutableStateOf("") }
    var remotos by remember { mutableStateOf<List<ItemBusca>?>(null) }
    var carregando by remember { mutableStateOf(false) }
    if (buscaRemota != null) {
        LaunchedEffect(termo) {
            delay(if (termo.isEmpty()) 0 else 300) // espera parar de digitar
            carregando = true
            remotos = runCatching { buscaRemota(termo) }.getOrDefault(emptyList())
            carregando = false
        }
    }
    val lista = if (buscaRemota != null) remotos.orEmpty() else itens.filter { termo.isBlank() || combina(it, termo) }
    val foco = remember { FocusRequester() }
    LaunchedEffect(Unit) { runCatching { foco.requestFocus() } }

    Dialog(onDismissRequest = aoFechar, properties = DialogProperties(usePlatformDefaultWidth = false)) {
        Surface(Modifier.fillMaxSize(), color = MaterialTheme.colorScheme.background) {
            Column(Modifier.fillMaxSize().imePadding()) {
                BarraTopo(titulo, if (buscaRemota == null) "${lista.size} de ${itens.size}" else null, aoFechar)
                OutlinedTextField(
                    termo, { termo = it },
                    placeholder = { Text(dica) },
                    leadingIcon = { Icon(Icons.Filled.Search, null) },
                    trailingIcon = { if (carregando) CircularProgressIndicator(Modifier.size(20.dp), strokeWidth = 2.dp) },
                    singleLine = true,
                    shape = MaterialTheme.shapes.medium,
                    modifier = Modifier.fillMaxWidth().padding(12.dp).focusRequester(foco),
                )
                LazyColumn(Modifier.fillMaxSize()) {
                    if (opcaoVazia != null && termo.isBlank()) {
                        item {
                            LinhaBusca(ItemBusca("", opcaoVazia), escolhido.isNullOrEmpty(), fotoDe) { aoEscolher(null) }
                            HorizontalDivider(color = CoresOee.atual.borda)
                        }
                    }
                    items(lista, key = { it.id }) { item ->
                        LinhaBusca(item, item.id == escolhido, fotoDe) { aoEscolher(item) }
                        HorizontalDivider(color = CoresOee.atual.borda)
                    }
                    if (lista.isEmpty() && !carregando) {
                        item {
                            Text(
                                if (termo.isBlank()) "Nada para escolher aqui." else "Nada encontrado para \"$termo\".",
                                style = MaterialTheme.typography.bodyLarge, color = MaterialTheme.colorScheme.onSurfaceVariant,
                                modifier = Modifier.padding(20.dp),
                            )
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun LinhaBusca(item: ItemBusca, marcado: Boolean, fotoDe: (suspend (Int) -> ByteArray?)?, aoTocar: () -> Unit) {
    Row(
        Modifier
            .fillMaxWidth()
            .background(if (marcado) MaterialTheme.colorScheme.primaryContainer else MaterialTheme.colorScheme.background)
            .clickable(onClick = aoTocar)
            .heightIn(min = 60.dp)
            .padding(horizontal = 16.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        if (item.pessoa != null) {
            Avatar(item.pessoa, fotoDe, 44.dp)
            Spacer(Modifier.width(12.dp))
        }
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            Text(item.titulo, style = MaterialTheme.typography.bodyLarge, fontWeight = FontWeight.Medium, maxLines = 2, overflow = TextOverflow.Ellipsis)
            if (!item.subtitulo.isNullOrBlank()) {
                Text(item.subtitulo, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant,
                    maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
        }
        if (marcado) Icon(Icons.Filled.Check, "Escolhido", tint = MaterialTheme.colorScheme.primary)
    }
}

/** Foto de perfil (baixada do portal) ou, sem foto, as iniciais num círculo verde. */
@Composable
fun Avatar(pessoa: PessoaApp, fotoDe: (suspend (Int) -> ByteArray?)?, tamanho: Dp = 40.dp) {
    val imagem: ImageBitmap? by produceState<ImageBitmap?>(null, pessoa.id, pessoa.foto) {
        value = if (pessoa.foto && fotoDe != null) {
            runCatching { fotoDe(pessoa.id)?.let { b -> BitmapFactory.decodeByteArray(b, 0, b.size)?.asImageBitmap() } }.getOrNull()
        } else null
    }
    Box(
        Modifier.size(tamanho).clip(CircleShape).background(MaterialTheme.colorScheme.primaryContainer),
        contentAlignment = Alignment.Center,
    ) {
        val img = imagem
        if (img != null) {
            Image(img, contentDescription = null, contentScale = ContentScale.Crop, modifier = Modifier.fillMaxSize())
        } else {
            Text(pessoa.iniciais, style = MaterialTheme.typography.titleMedium, color = MaterialTheme.colorScheme.onPrimaryContainer)
        }
    }
}
