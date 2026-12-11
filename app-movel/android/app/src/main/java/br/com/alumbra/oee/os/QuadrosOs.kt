package br.com.alumbra.oee.os

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.DatePicker
import androidx.compose.material3.DatePickerDialog
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.rememberDatePickerState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import br.com.alumbra.oee.ui.BotaoPrincipal
import br.com.alumbra.oee.ui.Cartao
import br.com.alumbra.oee.ui.CoresOee
import br.com.alumbra.oee.ui.Selo
import br.com.alumbra.oee.ui.Situacao
import java.text.NumberFormat
import java.time.Instant
import java.time.LocalDate
import java.time.ZoneOffset
import java.time.format.DateTimeFormatter
import java.util.Locale

private val reais: NumberFormat = NumberFormat.getCurrencyInstance(Locale.forLanguageTag("pt-BR"))

fun reais(valor: Double): String = reais.format(valor)

/**
 * Quadro "Apontamento de horas" da OS no app (0.25.0+), igual ao do portal: "Apontar como" (o próprio e, para quem
 * aprova OS da área, os mantenedores dela), "Iniciar apontamento" para a pessoa escolhida, "Lançar horas manualmente"
 * e a lista (mantenedor, início, fim, normal, extra, descrição, lançado por). O apontamento de outro que está rodando
 * pode ser encerrado por quem aprova OS da área (a mesma regra do portal).
 */
@Composable
fun CartaoApontamentoHoras(
    os: OsApp,
    aberta: Boolean,
    temApontamentoRodando: Boolean,
    ocupado: Boolean,
    comoInicial: Int?,
    aoIniciar: (mantenedorId: Int?) -> Unit,
    aoEncerrarDeOutro: (apontamentoId: Int, descricao: String) -> Unit,
    aoLancar: (mantenedorId: Int, inicio: String, fim: String, descricao: String?) -> Unit,
) {
    val opcoes = os.apontarComo
    var comoId by remember(os.id, opcoes) {
        mutableStateOf(opcoes.firstOrNull { it.id == comoInicial }?.id ?: opcoes.firstOrNull()?.id)
    }
    val como = opcoes.firstOrNull { it.id == comoId }
    var escolhendo by remember { mutableStateOf(false) }
    var lancando by remember { mutableStateOf(false) }
    var encerrando by remember { mutableStateOf<ApontamentoOs?>(null) }

    Cartao {
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            if (aberta && os.podeExecutar && como != null) {
                if (opcoes.size > 1) {
                    Text("APONTAR COMO", style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    OutlinedButton(onClick = { escolhendo = true }, enabled = !ocupado, modifier = Modifier.fillMaxWidth().heightIn(min = 48.dp),
                        shape = MaterialTheme.shapes.medium) {
                        Text(como.nome, modifier = Modifier.weight(1f))
                        Text("▾")
                    }
                }
                val rodandoDele = os.apontamentos.any { it.fim == null && it.mantenedorId == como.id }
                val bloqueado = rodandoDele || (como.eu && temApontamentoRodando)
                BotaoPrincipal(
                    texto = when {
                        rodandoDele -> if (como.eu) "Você está apontando nesta OS" else "${como.nome} já está apontando nesta OS"
                        como.eu && temApontamentoRodando -> "Você já tem um apontamento rodando"
                        como.eu -> "Iniciar apontamento"
                        else -> "Iniciar apontamento para ${como.nome}"
                    },
                    aoTocar = { aoIniciar(if (como.eu) null else como.id) },
                    habilitado = !bloqueado && !ocupado,
                    carregando = ocupado,
                )
                if (os.podeLancarHoras) {
                    OutlinedButton(onClick = { lancando = true }, enabled = !ocupado, modifier = Modifier.fillMaxWidth().height(48.dp),
                        shape = MaterialTheme.shapes.medium) { Text("Lançar horas manualmente") }
                }
            }
            if (os.apontamentos.isEmpty()) {
                Text("Nenhum apontamento ainda.", color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
            os.apontamentos.forEachIndexed { i, a ->
                if (i > 0 || (aberta && os.podeExecutar)) HorizontalDivider(color = CoresOee.atual.borda)
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(a.mantenedor.orEmpty(), style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold, modifier = Modifier.weight(1f))
                    if (a.fim == null) Selo("Rodando", Situacao.OK) else Text(duracao(a.minutos.toLong()), style = MaterialTheme.typography.labelLarge)
                }
                Text("${a.inicio} – ${a.fim ?: "agora"}", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                if (a.fim != null && (a.minutosNormais != null || a.minutosExtras != null)) {
                    Text("Normal ${duracao((a.minutosNormais ?: 0).toLong())} · Extra ${duracao((a.minutosExtras ?: 0).toLong())}",
                        style = MaterialTheme.typography.bodySmall)
                }
                if (!a.descricao.isNullOrBlank()) Text(a.descricao, style = MaterialTheme.typography.bodyMedium)
                if (a.lancadoPor != null) {
                    Text("Lançado por ${a.lancadoPor}", style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
                val minha = opcoes.firstOrNull { it.eu }?.id == a.mantenedorId
                if (a.fim == null && !minha && aberta && os.podeLancarHoras) {
                    TextButton(onClick = { encerrando = a }, enabled = !ocupado) { Text("Encerrar apontamento de ${a.mantenedor.orEmpty()}") }
                }
            }
        }
    }

    if (escolhendo) {
        SeletorBusca(
            titulo = "Apontar como",
            itens = opcoes.map { ItemBusca(it.id.toString(), it.nome) },
            escolhido = comoId?.toString(),
            aoEscolher = { item -> escolhendo = false; item?.id?.toIntOrNull()?.let { comoId = it } },
            aoFechar = { escolhendo = false },
            dica = "Buscar mantenedor por nome…",
        )
    }
    encerrando?.let { a ->
        var descricao by remember(a.id) { mutableStateOf(a.descricao.orEmpty()) }
        AlertDialog(
            onDismissRequest = { encerrando = null },
            title = { Text("Encerrar apontamento") },
            text = {
                Column {
                    Text("${a.mantenedor} · desde ${a.inicio}")
                    OutlinedTextField(descricao, { descricao = it }, label = { Text("Descrição do serviço") },
                        modifier = Modifier.fillMaxWidth().padding(top = 8.dp), minLines = 2)
                }
            },
            confirmButton = {
                TextButton(enabled = descricao.isNotBlank(), onClick = { encerrando = null; aoEncerrarDeOutro(a.id, descricao.trim()) }) { Text("Encerrar") }
            },
            dismissButton = { TextButton(onClick = { encerrando = null }) { Text("Cancelar") } },
        )
    }
    if (lancando) {
        DialogoLancarHoras(opcoes, comoId, aoFechar = { lancando = false }) { id, inicio, fim, descricao ->
            lancando = false
            aoLancar(id, inicio, fim, descricao)
        }
    }
}

/** "Lançar horas manualmente": mantenedor, dia, horário inicial e final (hh:mm) e descrição. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun DialogoLancarHoras(opcoes: List<ComoNaOs>, comoInicial: Int?, aoFechar: () -> Unit, aoLancar: (Int, String, String, String?) -> Unit) {
    var comoId by remember { mutableStateOf(comoInicial ?: opcoes.firstOrNull()?.id) }
    var dia by remember { mutableStateOf(LocalDate.now()) }
    var inicio by remember { mutableStateOf("") }
    var fim by remember { mutableStateOf("") }
    var descricao by remember { mutableStateOf("") }
    var escolhendo by remember { mutableStateOf(false) }
    var calendario by remember { mutableStateOf(false) }
    val hora = Regex("^([01]?\\d|2[0-3]):[0-5]\\d$")
    val valido = comoId != null && hora.matches(inicio) && hora.matches(fim)

    AlertDialog(
        onDismissRequest = aoFechar,
        title = { Text("Lançar horas manualmente") },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedButton(onClick = { escolhendo = true }, modifier = Modifier.fillMaxWidth(), shape = MaterialTheme.shapes.medium) {
                    Text("Mantenedor: " + (opcoes.firstOrNull { it.id == comoId }?.nome ?: "escolha"), modifier = Modifier.weight(1f))
                }
                OutlinedButton(onClick = { calendario = true }, modifier = Modifier.fillMaxWidth(), shape = MaterialTheme.shapes.medium) {
                    Text("Dia: " + dia.format(DateTimeFormatter.ofPattern("dd/MM/yyyy")), modifier = Modifier.weight(1f))
                }
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(inicio, { inicio = it.take(5) }, label = { Text("Início (hh:mm)") }, singleLine = true,
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number), modifier = Modifier.weight(1f))
                    OutlinedTextField(fim, { fim = it.take(5) }, label = { Text("Fim (hh:mm)") }, singleLine = true,
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number), modifier = Modifier.weight(1f))
                }
                OutlinedTextField(descricao, { descricao = it }, label = { Text("Descrição do serviço") }, modifier = Modifier.fillMaxWidth(), minLines = 2)
                Text("Normal × extra é separado pela jornada do mantenedor.", style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
        },
        confirmButton = {
            TextButton(enabled = valido, onClick = {
                val d = dia.toString()
                aoLancar(comoId!!, "$d ${inicio.padStart(5, '0')}", "$d ${fim.padStart(5, '0')}", descricao.trim().ifBlank { null })
            }) { Text("Lançar") }
        },
        dismissButton = { TextButton(onClick = aoFechar) { Text("Cancelar") } },
    )
    if (escolhendo) {
        SeletorBusca("Mantenedor", opcoes.map { ItemBusca(it.id.toString(), it.nome) }, comoId?.toString(),
            aoEscolher = { item -> escolhendo = false; item?.id?.toIntOrNull()?.let { comoId = it } },
            aoFechar = { escolhendo = false }, dica = "Buscar mantenedor por nome…")
    }
    if (calendario) {
        val estado = rememberDatePickerState(initialSelectedDateMillis = dia.atStartOfDay(ZoneOffset.UTC).toInstant().toEpochMilli())
        DatePickerDialog(
            onDismissRequest = { calendario = false },
            confirmButton = {
                TextButton(onClick = {
                    estado.selectedDateMillis?.let { dia = Instant.ofEpochMilli(it).atZone(ZoneOffset.UTC).toLocalDate() }
                    calendario = false
                }) { Text("OK") }
            },
            dismissButton = { TextButton(onClick = { calendario = false }) { Text("Cancelar") } },
        ) { DatePicker(estado) }
    }
}

/**
 * Quadro "Estoque" da OS no app (0.25.0+), igual ao do portal: escolher o produto do estoque da unidade da OS (com a
 * quantidade disponível), informar a quantidade e incluir (baixa na hora); remover devolve ao estoque.
 */
@Composable
fun CartaoEstoqueOs(estoque: EstoqueOs, ocupado: Boolean, aoIncluir: (produtoId: Int, quantidade: Int) -> Unit, aoRemover: (itemId: Int) -> Unit) {
    var produtoId by remember { mutableStateOf<Int?>(null) }
    var quantidade by remember { mutableStateOf("1") }
    var escolhendo by remember { mutableStateOf(false) }
    var remover by remember { mutableStateOf<ItemEstoqueOs?>(null) }
    val produto = estoque.produtos.firstOrNull { it.id == produtoId }
    val qtd = quantidade.toIntOrNull()

    Cartao {
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            if (estoque.pode) {
                OutlinedButton(onClick = { escolhendo = true }, enabled = !ocupado, modifier = Modifier.fillMaxWidth().heightIn(min = 48.dp),
                    shape = MaterialTheme.shapes.medium) {
                    Text(produto?.let { "${it.descricao} (${it.disponivel} disp.)" } ?: "Escolher produto do estoque…", modifier = Modifier.weight(1f))
                    Text("▾")
                }
                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(quantidade, { quantidade = it.filter(Char::isDigit).take(5) }, label = { Text("Quantidade") }, singleLine = true,
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number), modifier = Modifier.width(140.dp))
                    BotaoPrincipal(
                        texto = "Incluir",
                        aoTocar = { produtoId?.let { id -> qtd?.let { aoIncluir(id, it) } }; produtoId = null; quantidade = "1" },
                        habilitado = !ocupado && produto != null && qtd != null && qtd in 1..produto.disponivel,
                        modifier = Modifier.weight(1f),
                    )
                }
                if (produto != null && qtd != null && qtd > produto.disponivel) {
                    Text("Só há ${produto.disponivel} em estoque.", color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodySmall)
                }
                if (estoque.produtos.isEmpty()) {
                    Text("Nenhum produto ativo no estoque da unidade desta OS.", style = MaterialTheme.typography.bodySmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
            }
            if (estoque.itens.isEmpty()) {
                Text("Nenhum item do estoque usado nesta OS.", color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
            estoque.itens.forEach { item ->
                HorizontalDivider(color = CoresOee.atual.borda)
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Column(Modifier.weight(1f)) {
                        Text("${item.quantidade} × ${item.produto}", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold)
                        Text(listOfNotNull(item.valorTotal?.let(::reais), item.lancadoPor, item.data).joinToString(" · "),
                            style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                    if (estoque.pode) TextButton(onClick = { remover = item }, enabled = !ocupado) { Text("Remover") }
                }
            }
            if (estoque.total > 0) {
                Text("Total: ${reais(estoque.total)}", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold)
            }
        }
    }

    if (escolhendo) {
        SeletorBusca(
            titulo = "Produto do estoque",
            itens = estoque.produtos.map {
                ItemBusca(it.id.toString(), it.descricao, listOfNotNull("${it.disponivel} disponível(is)", it.marca, it.valorUnitario?.let(::reais)).joinToString(" · "))
            },
            escolhido = produtoId?.toString(),
            aoEscolher = { item -> escolhendo = false; produtoId = item?.id?.toIntOrNull() },
            aoFechar = { escolhendo = false },
            dica = "Buscar produto…",
        )
    }
    remover?.let { item ->
        AlertDialog(
            onDismissRequest = { remover = null },
            title = { Text("Remover da OS?") },
            text = { Text("${item.quantidade} × ${item.produto} volta para o estoque.") },
            confirmButton = { TextButton(onClick = { remover = null; aoRemover(item.id) }) { Text("Remover") } },
            dismissButton = { TextButton(onClick = { remover = null }) { Text("Cancelar") } },
        )
    }
}
