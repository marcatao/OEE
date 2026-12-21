package br.com.alumbra.oee.os

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import br.com.alumbra.oee.api.ErroApi
import br.com.alumbra.oee.ui.Aviso
import br.com.alumbra.oee.ui.BarraTopo
import br.com.alumbra.oee.ui.Cartao
import br.com.alumbra.oee.ui.Selo
import br.com.alumbra.oee.ui.Situacao
import br.com.alumbra.oee.ui.TituloSecao

/**
 * Detalhe da SS SÓ PARA LEITURA (0.33.0+, pedido do usuário em 21/12/2026): aberto ao tocar numa SS de "Minhas
 * solicitações" ou de "Meus chamados", em qualquer situação (pendente, aprovada, concluída, rejeitada, cancelada).
 * Mostra os dados, as fotos/vídeos da abertura, o histórico e a OS gerada ("Abrir a OS" só se o usuário vê a OS).
 */
@OptIn(ExperimentalLayoutApi::class)
@Composable
fun TelaDetalheSs(
    repositorio: RepositorioOs,
    ssId: Int,
    aoVoltar: () -> Unit,
    aoAbrirOs: (Int) -> Unit,
    aoPerderAcesso: (String) -> Unit,
) {
    var detalhe by remember { mutableStateOf<DetalheSs?>(null) }
    var erro by remember { mutableStateOf<String?>(null) }
    var aberto by remember { mutableStateOf<AnexoRemoto?>(null) }

    LaunchedEffect(ssId) {
        try {
            detalhe = repositorio.detalheSs(ssId)
        } catch (e: ErroApi) {
            if (e.semAcesso) aoPerderAcesso(e.message ?: "") else erro = e.message
        }
    }

    Column(Modifier.fillMaxSize().background(MaterialTheme.colorScheme.background)) {
        BarraTopo(detalhe?.let { "SS ${it.ss.numero}" } ?: "Solicitação", "Só leitura", aoVoltar)
        val d = detalhe
        if (d == null) {
            Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                if (erro != null) Aviso(erro!!, Situacao.ERRO, Modifier.padding(16.dp)) else CircularProgressIndicator()
            }
            return
        }
        val ss = d.ss
        Column(
            Modifier.weight(1f).verticalScroll(rememberScrollState()).padding(16.dp).navigationBarsPadding(),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            Cartao {
                Row(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalAlignment = Alignment.CenterVertically) {
                    Selo(ss.statusRotulo, Situacao.NEUTRA)
                    if (ss.maquinaParada) Selo("Máquina parada", Situacao.ERRO)
                }
                Text(ss.titulo, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold, modifier = Modifier.padding(top = 6.dp))
                Info("Unidade", d.unidade)
                Info("Área", ss.area)
                Info("Máquina", ss.maquina)
                Info("Local", d.local)
                Info("Centro de custo", d.centroCusto)
                Info("Tipo", ss.tipo)
                Info("Prioridade", ss.prioridade)
                Info("Solicitante", ss.solicitante)
                Info("Aberta em", ss.abertaEm)
                if (ss.motivoRejeicao != null) Aviso("Rejeitada: ${ss.motivoRejeicao}", Situacao.ERRO, Modifier.padding(top = 6.dp))
            }

            TituloSecao("Descrição")
            Cartao { Text(ss.descricao.ifBlank { "—" }) }

            TituloSecao("Fotos e vídeos")
            Cartao {
                if (d.anexos.isEmpty()) {
                    Text("A SS foi aberta sem fotos nem vídeos.", color = MaterialTheme.colorScheme.onSurfaceVariant)
                } else {
                    FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        d.anexos.forEach { a -> MiniaturaRemota(a, { repositorio.imagemAnexo(it) }) { aberto = a } }
                    }
                }
            }

            if (d.osNumero != null) {
                TituloSecao("OS gerada")
                Cartao {
                    Row(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalAlignment = Alignment.CenterVertically) {
                        Text("OS ${d.osNumero}", style = MaterialTheme.typography.titleMedium, modifier = Modifier.weight(1f))
                        d.osStatus?.let { Selo(it, Situacao.NEUTRA) }
                    }
                    Info("Concluída em", d.osConcluidaEm)
                    Info("Mantenedores", d.osMantenedores.joinToString(", ").ifBlank { null })
                    d.osId?.let { id ->
                        OutlinedButton(onClick = { aoAbrirOs(id) }, modifier = Modifier.fillMaxWidth().padding(top = 8.dp),
                            shape = MaterialTheme.shapes.medium) { Text("Abrir a OS") }
                    }
                }
            }

            TituloSecao("Histórico")
            Cartao {
                if (d.historico.isEmpty()) Text("Sem registros.", color = MaterialTheme.colorScheme.onSurfaceVariant)
                d.historico.forEach { (quando, texto) ->
                    Column(Modifier.fillMaxWidth().padding(vertical = 4.dp)) {
                        quando?.let { Text(it, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant) }
                        Text(texto, style = MaterialTheme.typography.bodyMedium)
                    }
                }
            }
        }
    }

    aberto?.let { a ->
        val lista = detalhe?.anexos.orEmpty()
        GaleriaTelaCheia(lista, lista.indexOf(a).coerceAtLeast(0), { repositorio.imagemAnexo(it) },
            { x, destino -> repositorio.baixarAnexo(x.id, destino) }) { aberto = null }
    }
}
