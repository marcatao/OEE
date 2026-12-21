package br.com.alumbra.oee.os

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.DatePicker
import androidx.compose.material3.DatePickerDialog
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.SelectableDates
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TimePicker
import androidx.compose.material3.rememberDatePickerState
import androidx.compose.material3.rememberTimePickerState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import java.time.Instant
import java.time.LocalDate
import java.time.LocalTime
import java.time.OffsetDateTime
import java.time.ZoneId
import java.time.ZoneOffset
import java.time.ZonedDateTime
import java.time.format.DateTimeFormatter

/**
 * "Data/hora da conclusão" (0.33.0+, pedido do usuário em 21/12/2026; a mesma regra do portal,
 * FluxoOrdemServico::conferirDataConclusao): padrão = agora ([valor] null); pode ser no passado, nunca no futuro nem
 * antes de [minimoIso] (abertura da OS ou fim do último apontamento). O portal confere de novo.
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun CampoDataConclusao(valor: ZonedDateTime?, minimoIso: String?, aoMudar: (ZonedDateTime?) -> Unit) {
    val fuso = ZoneId.systemDefault()
    val minimo = minimoIso?.let { runCatching { OffsetDateTime.parse(it).atZoneSameInstant(fuso) }.getOrNull() }
    var dia by remember { mutableStateOf<LocalDate?>(null) }
    var abrirData by remember { mutableStateOf(false) }
    val formato = DateTimeFormatter.ofPattern("dd/MM/yyyy HH:mm")

    Column(Modifier.padding(top = 8.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
        Text("Data/hora da conclusão", style = MaterialTheme.typography.labelLarge)
        Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            OutlinedButton(onClick = { abrirData = true }) { Text(valor?.format(formato) ?: "Agora") }
            if (valor != null) TextButton(onClick = { aoMudar(null) }) { Text("Voltar para agora") }
        }
        Text("Padrão = agora. Pode ser no passado" + (minimo?.let { " (a partir de ${it.format(formato)})" } ?: "") + "; nunca no futuro.",
            style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
    }

    if (abrirData) {
        val hojeUtc = LocalDate.now(fuso).atStartOfDay(ZoneOffset.UTC).toInstant().toEpochMilli()
        val minimoUtc = minimo?.toLocalDate()?.atStartOfDay(ZoneOffset.UTC)?.toInstant()?.toEpochMilli()
        val estado = rememberDatePickerState(
            initialSelectedDateMillis = (valor?.toLocalDate() ?: LocalDate.now(fuso)).atStartOfDay(ZoneOffset.UTC).toInstant().toEpochMilli(),
            selectableDates = object : SelectableDates {
                override fun isSelectableDate(utcTimeMillis: Long) = utcTimeMillis <= hojeUtc && (minimoUtc == null || utcTimeMillis >= minimoUtc)
            },
        )
        DatePickerDialog(
            onDismissRequest = { abrirData = false },
            confirmButton = {
                TextButton(onClick = {
                    dia = estado.selectedDateMillis?.let { Instant.ofEpochMilli(it).atZone(ZoneOffset.UTC).toLocalDate() }
                    abrirData = false
                }) { Text("Próximo: hora") }
            },
            dismissButton = { TextButton(onClick = { abrirData = false }) { Text("Cancelar") } },
        ) { DatePicker(estado, modifier = Modifier.padding(top = 8.dp)) }
    }

    dia?.let { d ->
        val inicial = valor?.toLocalTime() ?: LocalTime.now(fuso)
        val hora = rememberTimePickerState(inicial.hour, inicial.minute, is24Hour = true)
        var erro by remember(d) { mutableStateOf<String?>(null) }
        AlertDialog(
            onDismissRequest = { dia = null },
            title = { Text("Hora da conclusão") },
            text = {
                Column {
                    TimePicker(hora)
                    erro?.let { Text(it, color = MaterialTheme.colorScheme.error) }
                }
            },
            confirmButton = {
                TextButton(onClick = {
                    val escolhido = d.atTime(hora.hour, hora.minute).atZone(fuso)
                    erro = when {
                        escolhido.isAfter(ZonedDateTime.now(fuso).plusMinutes(1)) -> "Não pode ser no futuro."
                        minimo != null && escolhido.isBefore(minimo.withSecond(0).withNano(0)) -> "Não pode ser antes de ${minimo.format(formato)}."
                        else -> null
                    }
                    if (erro == null) {
                        aoMudar(escolhido)
                        dia = null
                    }
                }) { Text("OK") }
            },
            dismissButton = { TextButton(onClick = { dia = null }) { Text("Cancelar") } },
        )
    }
}
