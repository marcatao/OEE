package br.com.alumbra.oee.maquinas

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.DateRange
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import br.com.alumbra.oee.ui.CoresOee

/**
 * Previsão de término da OP (a mesma do portal): ícone, "Termina em ~2 dias e 5 h" e, embaixo, quando ("qui 03/12 às
 * 08:40"); sem máquina ou sem meta, "Prazo para terminar: indeterminado" e o motivo.
 */
@Composable
fun LinhaPrevisao(p: PrevisaoTermino, modifier: Modifier = Modifier) {
    val prevista = p.situacao == "prevista"
    val cor = when (p.situacao) {
        "prevista" -> MaterialTheme.colorScheme.primary
        "concluida" -> CoresOee.atual.ok
        else -> MaterialTheme.colorScheme.onSurfaceVariant
    }
    Row(
        modifier.fillMaxWidth().clip(MaterialTheme.shapes.medium).background(MaterialTheme.colorScheme.surfaceVariant).padding(12.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Box(Modifier.size(36.dp).clip(CircleShape).background(MaterialTheme.colorScheme.surface), contentAlignment = Alignment.Center) {
            Icon(Icons.Filled.DateRange, null, Modifier.size(20.dp), tint = cor)
        }
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            if (prevista && p.duracao != null) {
                Text("Termina em", style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                Text(p.duracao, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold, color = cor)
                p.quando?.let { Text(it, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant) }
            } else {
                Text(p.texto, style = MaterialTheme.typography.titleSmall, color = cor)
                Text(p.detalhe, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
        }
    }
}
