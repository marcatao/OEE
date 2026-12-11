package br.com.alumbra.oee.maquinas

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.Person
import androidx.compose.material.icons.filled.Search
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import br.com.alumbra.oee.api.ErroApi
import br.com.alumbra.oee.ui.Aviso
import br.com.alumbra.oee.ui.Situacao
import kotlinx.coroutines.delay

/** Busca dos operadores que podem responder pela máquina (GET /api/app/maquinas/{id}/operadores?q=). */
typealias BuscarOperadores = suspend (String) -> List<OperadorApp>

/**
 * Campo de busca + lista dos operadores (o mesmo da janela "Trocar operador" e do campo opcional das ações que
 * informam um apontamento). [marcadoId] = linha destacada; [atualId] = linha com a etiqueta "atual"; [topo] fica
 * acima do campo de busca (ex.: atalho "Eu assumo").
 */
@Composable
internal fun ColumnScope.ListaOperadores(
    buscar: BuscarOperadores,
    marcadoId: Int?,
    atualId: Int?,
    aoMarcar: (OperadorApp) -> Unit,
    aoMudarBusca: () -> Unit = {},
    aoReceber: (List<OperadorApp>) -> Unit = {},
    topo: @Composable () -> Unit = {},
) {
    var busca by remember { mutableStateOf("") }
    var operadores by remember { mutableStateOf<List<OperadorApp>?>(null) }
    var erroBusca by remember { mutableStateOf<String?>(null) }

    LaunchedEffect(busca) {
        if (busca.isNotEmpty()) delay(400) // espera parar de digitar
        try {
            val lista = buscar(busca.trim())
            operadores = lista
            aoReceber(lista)
            erroBusca = null
        } catch (e: ErroApi) {
            erroBusca = e.message
        }
    }

    Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
        topo()
        OutlinedTextField(
            value = busca,
            onValueChange = { busca = it; aoMudarBusca() },
            modifier = Modifier.fillMaxWidth(),
            placeholder = { Text("Buscar operador pelo nome") },
            leadingIcon = { Icon(Icons.Filled.Search, null) },
            singleLine = true,
            shape = MaterialTheme.shapes.medium,
        )
        if (erroBusca != null) Aviso(erroBusca!!, Situacao.ERRO)
    }
    LazyColumn(
        // Em tela baixa a lista encolhe (fill = false) para os botões de baixo continuarem visíveis.
        Modifier.weight(1f, fill = false).heightIn(max = 300.dp),
        contentPadding = PaddingValues(horizontal = 14.dp),
        verticalArrangement = Arrangement.spacedBy(6.dp),
    ) {
        items(operadores.orEmpty(), key = { it.id }) { o ->
            val marcado = marcadoId == o.id
            Row(
                Modifier
                    .fillMaxWidth()
                    .clip(MaterialTheme.shapes.medium)
                    .background(if (marcado) MaterialTheme.colorScheme.primaryContainer else MaterialTheme.colorScheme.surfaceVariant)
                    .border(2.dp, if (marcado) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.surfaceVariant, MaterialTheme.shapes.medium)
                    .clickable { aoMarcar(o) }
                    .padding(horizontal = 12.dp, vertical = 14.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Text(o.nome + if (o.eu) " (você)" else "", style = MaterialTheme.typography.titleMedium, modifier = Modifier.weight(1f))
                if (atualId == o.id) {
                    Text("atual", style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.primary)
                }
            }
        }
    }
    if (operadores == null && erroBusca == null) {
        CircularProgressIndicator(Modifier.align(Alignment.CenterHorizontally).padding(12.dp))
    } else if (operadores?.isEmpty() == true) {
        Text(
            "Nenhum operador encontrado.",
            color = MaterialTheme.colorScheme.onSurfaceVariant,
            modifier = Modifier.fillMaxWidth().padding(12.dp),
            textAlign = TextAlign.Center,
        )
    }
}

/** Texto de ajuda do campo opcional (vazio = regra automática do portal). */
internal const val AJUDA_OPERADOR_OPCIONAL = "Em branco, vale o operador responsável do turno."

/**
 * Campo "Operador responsável (opcional)" das ações que informam um apontamento (motivo da parada, OP do apontamento,
 * troca de OP). Vazio = "Automático" (o app não manda `operador_id`); tocar abre a lista ([aoEscolher]); o X limpa.
 * [informacao] = linha extra (ex.: o operador que o apontamento já tem).
 */
@Composable
internal fun CampoOperadorOpcional(
    escolhido: OperadorApp?,
    habilitado: Boolean,
    aoEscolher: () -> Unit,
    aoLimpar: () -> Unit,
    modifier: Modifier = Modifier,
    informacao: String? = null,
) {
    val apagado = MaterialTheme.colorScheme.onSurfaceVariant
    Column(modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(4.dp)) {
        Text("Operador responsável (opcional)", style = MaterialTheme.typography.labelLarge, color = apagado)
        Row(
            Modifier
                .fillMaxWidth()
                .clip(MaterialTheme.shapes.medium)
                .border(1.dp, if (escolhido != null) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.outline, MaterialTheme.shapes.medium)
                .clickable(enabled = habilitado, onClickLabel = "Escolher o operador responsável") { aoEscolher() }
                .padding(start = 12.dp, end = 4.dp)
                .heightIn(min = 52.dp),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            Icon(Icons.Filled.Person, null, tint = if (escolhido != null) MaterialTheme.colorScheme.primary else apagado, modifier = Modifier.size(22.dp))
            Spacer(Modifier.width(10.dp))
            Text(
                escolhido?.let { it.nome + if (it.eu) " (você)" else "" } ?: "Automático",
                style = MaterialTheme.typography.titleMedium,
                color = if (escolhido != null) MaterialTheme.colorScheme.onSurface else apagado,
                maxLines = 1,
                overflow = TextOverflow.Ellipsis,
                modifier = Modifier.weight(1f).padding(vertical = 12.dp),
            )
            if (escolhido != null) {
                IconButton(onClick = aoLimpar, enabled = habilitado) {
                    Icon(Icons.Filled.Close, contentDescription = "Limpar o operador (volta ao automático)")
                }
            } else {
                TextButton(onClick = aoEscolher, enabled = habilitado) { Text("Escolher") }
            }
        }
        if (informacao != null) Text(informacao, style = MaterialTheme.typography.bodyMedium, color = apagado)
        Text(AJUDA_OPERADOR_OPCIONAL, style = MaterialTheme.typography.labelSmall, color = apagado)
    }
}

/**
 * "Página" da janela para escolher o operador do campo opcional: toque num nome = escolhe e volta; "Automático"
 * limpa a escolha. Desenhada no lugar do conteúdo da janela (não abre outra janela por cima).
 */
@Composable
internal fun ColumnScope.SeletorOperadorOpcional(
    buscar: BuscarOperadores,
    escolhido: OperadorApp?,
    atualId: Int?,
    aoEscolher: (OperadorApp?) -> Unit,
    aoVoltar: () -> Unit,
) {
    CabecalhoDialogo("Operador responsável", "Opcional. $AJUDA_OPERADOR_OPCIONAL", Situacao.OK)
    ListaOperadores(buscar = buscar, marcadoId = escolhido?.id, atualId = atualId, aoMarcar = { aoEscolher(it) })
    Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
        if (escolhido != null) {
            TextButton(onClick = { aoEscolher(null) }, modifier = Modifier.align(Alignment.CenterHorizontally)) {
                Text("Automático (sem escolher operador)")
            }
        }
        TextButton(onClick = aoVoltar, modifier = Modifier.align(Alignment.CenterHorizontally)) { Text("Voltar") }
    }
}
