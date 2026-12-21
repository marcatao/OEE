package br.com.alumbra.oee.os

import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.DatePicker
import androidx.compose.material3.DatePickerDialog
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.FilterChip
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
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
import androidx.compose.ui.unit.dp
import br.com.alumbra.oee.ui.Cartao
import java.time.Instant
import java.time.LocalDate
import java.time.ZoneOffset
import java.time.format.DateTimeFormatter

/**
 * Topo da aba "Minhas OS" (0.22.0+): "Apontar como" (o mantenedor escolhido, com a jornada e as horas de hoje) e os
 * filtros da fila — emitida de/até, situações e responsável —, os mesmos da página "Apontar horas" do portal.
 */
@OptIn(ExperimentalLayoutApi::class)
@Composable
fun CabecalhoFila(
    como: ApontarComo?,
    filtro: FiltroFila,
    quantidade: Int?,
    aoTrocarMantenedor: () -> Unit,
    aoFiltrar: (FiltroFila) -> Unit,
) {
    var dataAberta by remember { mutableStateOf<String?>(null) } // "de" | "ate"
    Cartao {
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            if (como != null && como.escolhidoNome != null) {
                Text("APONTAR COMO", style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                if (como.opcoes.size > 1) {
                    OutlinedButton(onClick = aoTrocarMantenedor, modifier = Modifier.fillMaxWidth().heightIn(min = 48.dp),
                        shape = MaterialTheme.shapes.medium) {
                        Text(if (como.eu) "Eu (${como.escolhidoNome})" else como.escolhidoNome, modifier = Modifier.weight(1f))
                        Text("▾")
                    }
                } else {
                    Text(como.escolhidoNome, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
                }
                Text(
                    listOfNotNull(como.jornada?.let { "Jornada $it" }, "Hoje: ${duracao(como.hojeMinutos.toLong())} apontadas").joinToString(" · "),
                    style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
                if (!como.eu) {
                    Text("Ao abrir uma OS, \"Iniciar apontamento\" começa para ${como.escolhidoNome} (o \"lançado por\" fica com você).",
                        style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.primary)
                }
            }

            // 0.33.0+: "Todas as OS das minhas áreas executantes" (todas as OS das áreas do mantenedor escolhido, de
            // qualquer responsável); desmarcado = as dele e as sem responsável, como antes.
            if (como?.escolhidoNome != null) {
                val de = if (como.eu) "minhas áreas executantes" else "áreas executantes de ${como.escolhidoNome}"
                FilterChip(
                    selected = filtro.areas, onClick = { aoFiltrar(filtro.copy(areas = !filtro.areas)) },
                    label = { Text("Todas as OS das $de" + (como.areas.takeIf { it.isNotEmpty() }?.joinToString(", ", " (", ")") ?: "")) },
                    modifier = Modifier.fillMaxWidth(),
                )
            }

            Text("EMITIDA", style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
                OutlinedButton(onClick = { dataAberta = "de" }, modifier = Modifier.weight(1f), shape = MaterialTheme.shapes.medium) {
                    Text("De: " + (filtro.de?.let(::dataCurta) ?: "—"), maxLines = 1)
                }
                OutlinedButton(onClick = { dataAberta = "ate" }, modifier = Modifier.weight(1f), shape = MaterialTheme.shapes.medium) {
                    Text("Até: " + (filtro.ate?.let(::dataCurta) ?: "—"), maxLines = 1)
                }
            }

            Text("SITUAÇÃO", style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                como?.situacoes.orEmpty().forEach { s ->
                    val marcada = s.valor in filtro.situacoes
                    FilterChip(selected = marcada, onClick = {
                        aoFiltrar(filtro.copy(situacoes = if (marcada) filtro.situacoes - s.valor else filtro.situacoes + s.valor))
                    }, label = { Text(s.rotulo, maxLines = 1, softWrap = false) })
                }
            }

            Text("RESPONSÁVEL", style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                como?.responsavel.orEmpty().forEach { r ->
                    FilterChip(selected = filtro.responsavel == r.valor, onClick = { aoFiltrar(filtro.copy(responsavel = r.valor)) },
                        label = { Text(r.rotulo, maxLines = 1, softWrap = false) })
                }
            }

            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(quantidade?.let { if (it == 1) "1 OS encontrada" else "$it OS encontradas" } ?: "Carregando…",
                    style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.SemiBold, modifier = Modifier.weight(1f))
                if (filtro.ativo) TextButton(onClick = { aoFiltrar(FiltroFila(areas = filtro.areas)) }) { Text("Limpar filtros") }
            }
        }
    }

    dataAberta?.let { qual -> SeletorData(if (qual == "de") filtro.de else filtro.ate, aoFechar = { dataAberta = null }) { escolhida ->
        dataAberta = null
        aoFiltrar(if (qual == "de") filtro.copy(de = escolhida) else filtro.copy(ate = escolhida))
    } }
}

/** Calendário para escolher uma data ("Limpar" = sem data). Devolve "aaaa-mm-dd". */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun SeletorData(atual: String?, aoFechar: () -> Unit, aoEscolher: (String?) -> Unit) {
    val inicial = atual?.let { runCatching { LocalDate.parse(it).atStartOfDay(ZoneOffset.UTC).toInstant().toEpochMilli() }.getOrNull() }
    val estado = rememberDatePickerState(initialSelectedDateMillis = inicial)
    DatePickerDialog(
        onDismissRequest = aoFechar,
        confirmButton = {
            TextButton(onClick = {
                aoEscolher(estado.selectedDateMillis?.let { Instant.ofEpochMilli(it).atZone(ZoneOffset.UTC).toLocalDate().toString() })
            }) { Text("OK") }
        },
        dismissButton = { TextButton(onClick = { aoEscolher(null) }) { Text("Limpar") } },
    ) { DatePicker(estado, modifier = Modifier.padding(top = 8.dp)) }
}

private fun dataCurta(iso: String): String =
    runCatching { LocalDate.parse(iso).format(DateTimeFormatter.ofPattern("dd/MM/yy")) }.getOrDefault(iso)
