package br.com.alumbra.oee.os

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import br.com.alumbra.oee.api.ErroApi
import br.com.alumbra.oee.ui.Aviso
import br.com.alumbra.oee.ui.BarraTopo
import br.com.alumbra.oee.ui.BotaoPrincipal
import br.com.alumbra.oee.ui.Cartao
import br.com.alumbra.oee.ui.CoresOee
import br.com.alumbra.oee.ui.Selo
import br.com.alumbra.oee.ui.Situacao
import br.com.alumbra.oee.ui.TituloSecao
import kotlinx.coroutines.launch

/**
 * Detalhe da OS: dados, checklist da preventiva, mantenedores (com "Adicionar mantenedor"), apontamentos, iniciar
 * apontamento (cronômetro), aguardar material / aguardar solicitante / retomar / concluir e avaliar.
 */
@Composable
fun TelaDetalheOs(
    repositorio: RepositorioOs,
    osId: Int,
    temApontamentoRodando: Boolean,
    aoVoltar: () -> Unit,
    aoIniciou: () -> Unit,
    aoAvaliar: (Int) -> Unit,
    aoVerChat: (numero: String?) -> Unit = {},
    aoPerderAcesso: (String) -> Unit,
) {
    var os by remember { mutableStateOf<OsApp?>(null) }
    var erro by remember { mutableStateOf<String?>(null) }
    var ocupado by remember { mutableStateOf(false) }
    var acaoConfirmar by remember { mutableStateOf<Pair<String, String>?>(null) }
    var verImagens by remember { mutableStateOf(false) }
    val escopo = rememberCoroutineScope()

    fun executar(bloco: suspend () -> OsApp, depois: (OsApp) -> Unit = {}) {
        escopo.launch {
            ocupado = true
            try {
                val r = bloco()
                os = r
                erro = null
                depois(r)
            } catch (e: ErroApi) {
                if (e.semAcesso) aoPerderAcesso(e.message ?: "") else erro = e.message
            } finally {
                ocupado = false
            }
        }
    }
    LaunchedEffect(osId) { executar({ repositorio.detalhe(osId) }) }

    Column(Modifier.fillMaxSize().background(MaterialTheme.colorScheme.background)) {
        BarraTopo(os?.let { "OS ${it.numero}" } ?: "Ordem de serviço", os?.statusRotulo, aoVoltar)
        val d = os
        if (d == null) {
            Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                if (erro != null) Aviso(erro!!, Situacao.ERRO, Modifier.padding(16.dp)) else CircularProgressIndicator()
            }
            return
        }
        Column(
            Modifier.verticalScroll(rememberScrollState()).padding(16.dp).navigationBarsPadding(),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            if (erro != null) Aviso(erro!!, Situacao.ERRO)
            Cartao {
                Text(d.titulo, style = MaterialTheme.typography.titleLarge)
                Spacer(Modifier.height(6.dp))
                SelosOs(d.prioridade, d.maquinaParada)
                Spacer(Modifier.height(10.dp))
                Text(d.descricao.orEmpty(), style = MaterialTheme.typography.bodyLarge)
                HorizontalDivider(Modifier.padding(vertical = 12.dp), color = CoresOee.atual.borda)
                Info("Máquina", d.maquina)
                Info("Área executante", d.area)
                Info("Setor", d.setor)
                Info("Centro de custo", d.centroCusto)
                Info("Solicitante", d.solicitante)
                Info("Aberta em", d.abertura)
                Info("Tipo", d.tipo)
                Info("Preventiva", d.plano)
                Info("Responsável", d.responsavel)
                if (d.totalMinutos > 0) Info("Horas apontadas", duracao(d.totalMinutos.toLong()))
                if (!d.solucao.isNullOrBlank()) Info("Solução", d.solucao)
            }

            // "Ver imagens (N)" (fotos e vídeos da SS e os anexados depois) e "Ver chat" (interações e histórico, como no portal).
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedButton(onClick = { verImagens = true }, enabled = d.imagens > 0, modifier = Modifier.weight(1f).height(50.dp),
                    shape = MaterialTheme.shapes.medium) { Text(if (d.imagens > 0) "Ver imagens (${d.imagens})" else "Sem imagens", maxLines = 1) }
                OutlinedButton(onClick = { aoVerChat(d.numero) }, modifier = Modifier.weight(1f).height(50.dp),
                    shape = MaterialTheme.shapes.medium) { Text("Ver chat", maxLines = 1) }
            }

            val aberta = d.status in listOf("aberta", "em_execucao", "aguardando_material", "aguard_solicitante")
            // Quadros na ordem do portal (10/12/2026): Apontamento de horas e Estoque, depois as ações.
            TituloSecao("Apontamento de horas")
            CartaoApontamentoHoras(
                os = d, aberta = aberta, temApontamentoRodando = temApontamentoRodando, ocupado = ocupado,
                // O "Apontar como" escolhido em "Minhas OS" já vem marcado.
                comoInicial = repositorio.apontarComoId,
                aoIniciar = { id -> executar({ repositorio.iniciar(d.id, id) }) { aoIniciou() } },
                aoEncerrarDeOutro = { apId, descricao -> executar({ repositorio.encerrarDeOutro(apId, descricao) }) },
                aoLancar = { id, inicio, fim, descricao -> executar({ repositorio.lancarHoras(d.id, id, inicio, fim, descricao) }) },
            )
            d.estoque?.takeIf { it.pode || it.itens.isNotEmpty() }?.let { estoque ->
                TituloSecao("Estoque")
                CartaoEstoqueOs(estoque, ocupado,
                    aoIncluir = { produtoId, qtd -> executar({ repositorio.incluirEstoque(d.id, produtoId, qtd) }) },
                    aoRemover = { itemId -> executar({ repositorio.removerEstoque(itemId) }) })
            }

            if (d.podeExecutar && aberta) {
                d.acoes.forEach { (acao, rotulo) ->
                    OutlinedButton(onClick = { acaoConfirmar = acao to rotulo }, enabled = !ocupado,
                        modifier = Modifier.fillMaxWidth().height(50.dp), shape = MaterialTheme.shapes.medium) { Text(rotulo) }
                }
            }
            if (d.podeAvaliar) {
                BotaoPrincipal("Avaliação do solicitante", { aoAvaliar(d.id) })
            }

            if (d.checklist.isNotEmpty()) {
                CartaoChecklist(d.checklist, d.respostasChecklist, d.podeResponderChecklist, ocupado) { alterados ->
                    executar({ repositorio.responderChecklist(d.id, alterados) })
                }
            } else if (d.checklistAviso != null) {
                Aviso(d.checklistAviso, Situacao.ALERTA, titulo = "Checklist da preventiva")
            }

            TituloSecao("Mantenedores")
            CartaoMantenedores(d, ocupado, aoAdicionar = { id -> executar({ repositorio.adicionarMantenedor(osId, id) }) },
                aoRemover = { id -> executar({ repositorio.removerMantenedor(osId, id) }) })


        }
    }

    if (verImagens) {
        TelaImagensOs("Imagens da OS ${os?.numero.orEmpty()}", { repositorio.galeria(osId) }, { id -> repositorio.imagemInteracao(id) },
            { a, destino -> repositorio.baixarInteracao(a.id, destino) }) { verImagens = false }
    }

    acaoConfirmar?.let { (acao, rotulo) ->
        var obs by remember(acao) { mutableStateOf("") }
        var concluidaEm by remember(acao) { mutableStateOf<java.time.ZonedDateTime?>(null) }
        AlertDialog(
            onDismissRequest = { acaoConfirmar = null },
            title = { Text(rotulo) },
            text = {
                Column {
                    if (acao == "concluir") Text("Ao concluir, o solicitante avalia o serviço.")
                    if (acao == "aguardar_solicitante") Text("O solicitante é avisado. Quando ele responder na conversa da OS (no portal), ela volta sozinha para \"Em execução\".")
                    if (acao == "concluir") os?.impedimentosConcluir?.takeIf { it.isNotEmpty() }?.let {
                        Aviso(it.joinToString("\n"), Situacao.ALERTA, Modifier.padding(top = 8.dp), titulo = "Ainda não dá para concluir")
                    }
                    if (acao == "concluir") CampoDataConclusao(concluidaEm, os?.conclusaoMinimo) { concluidaEm = it }
                    Spacer(Modifier.width(8.dp))
                    OutlinedTextField(obs, { obs = it }, label = { Text(when (acao) { "concluir" -> "Solução (o que foi feito)"; "aguardar_solicitante" -> "O que você espera do solicitante (opcional)"; else -> "Observação" }) },
                        modifier = Modifier.fillMaxWidth().padding(top = 8.dp), minLines = 2)
                }
            },
            confirmButton = {
                TextButton(onClick = {
                    acaoConfirmar = null
                    // "Data/hora da conclusão" (0.33.0+): "Agora" = a hora do envio.
                    val quando = if (acao == "concluir") (concluidaEm ?: java.time.ZonedDateTime.now()).withSecond(0).withNano(0)
                        .format(java.time.format.DateTimeFormatter.ISO_OFFSET_DATE_TIME) else null
                    executar({ repositorio.acao(osId, acao, obs.ifBlank { null }, quando) })
                }) { Text("Confirmar") }
            },
            dismissButton = { TextButton(onClick = { acaoConfirmar = null }) { Text("Cancelar") } },
        )
    }
}

@Composable
fun Info(rotulo: String, valor: String?) {
    if (valor.isNullOrBlank()) return
    Row(Modifier.fillMaxWidth().padding(vertical = 3.dp)) {
        Text(rotulo, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.width(130.dp))
        Text(valor, style = MaterialTheme.typography.bodyMedium, modifier = Modifier.weight(1f))
    }
}
