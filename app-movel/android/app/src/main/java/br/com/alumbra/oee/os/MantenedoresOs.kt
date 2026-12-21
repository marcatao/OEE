package br.com.alumbra.oee.os

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.AlertDialog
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
import br.com.alumbra.oee.ui.Cartao
import br.com.alumbra.oee.ui.CoresOee
import br.com.alumbra.oee.ui.Selo
import br.com.alumbra.oee.ui.Situacao
import kotlinx.coroutines.launch

/**
 * Mantenedores da OS: quem está nela (principal, apontando agora, sem apontamento), "Adicionar mantenedor" e "Remover"
 * (só quem ainda não apontou horas). Mostra também o que ainda impede concluir a OS (apontamento aberto de outro,
 * mantenedor sem apontamento) — as mesmas regras do portal.
 */
@Composable
fun CartaoMantenedores(os: OsApp, ocupado: Boolean, aoAdicionar: (Int) -> Unit, aoRemover: (Int) -> Unit) {
    var escolher by remember { mutableStateOf(false) }
    var remover by remember { mutableStateOf<MantenedorOs?>(null) }
    var motivo by remember { mutableStateOf<String?>(null) }
    var busca by remember { mutableStateOf("") }
    val aberta = os.status in listOf("aberta", "em_execucao", "aguardando_material", "aguard_solicitante")
    Cartao {
        if (os.mantenedores.isEmpty()) Text("Nenhum mantenedor na OS ainda.", color = MaterialTheme.colorScheme.onSurfaceVariant)
        os.mantenedores.forEach { m ->
            Row(Modifier.fillMaxWidth().padding(vertical = 4.dp), verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                Text(m.nome, style = MaterialTheme.typography.bodyLarge, modifier = Modifier.weight(1f))
                if (m.principal) Selo("Principal", Situacao.NEUTRA)
                if (m.apontando) Selo("Apontando", Situacao.OK)
                if (m.podeRemover) {
                    TextButton(onClick = { remover = m }, enabled = !ocupado) { Text("Remover", color = CoresOee.atual.erro) }
                } else if (m.motivoNaoRemover != null) {
                    // 0.33.0+: com apontamento (ou apontando agora) não sai; o toque mostra o motivo.
                    TextButton(onClick = { motivo = "${m.nome} ${m.motivoNaoRemover}" }) {
                        Text("Remover", color = MaterialTheme.colorScheme.onSurfaceVariant.copy(alpha = 0.5f))
                    }
                }
            }
        }
        if (aberta && os.podeExecutar) {
            Spacer(Modifier.height(10.dp))
            OutlinedButton(onClick = { escolher = true }, enabled = !ocupado,
                modifier = Modifier.fillMaxWidth().height(50.dp), shape = MaterialTheme.shapes.medium) { Text("Adicionar mantenedor") }
        }
        if (aberta && os.impedimentosConcluir.isNotEmpty()) {
            Spacer(Modifier.height(10.dp))
            Aviso(os.impedimentosConcluir.joinToString("\n"), Situacao.ALERTA, titulo = "Para concluir a OS")
        }
    }

    if (escolher) {
        AlertDialog(
            onDismissRequest = { escolher = false },
            title = { Text("Adicionar mantenedor") },
            text = {
                Column(Modifier.verticalScroll(rememberScrollState())) {
                    if (os.mantenedoresDisponiveis.isEmpty()) {
                        Text("Nenhum outro mantenedor ativo nesta unidade.")
                    } else {
                        // 0.33.0+: mantenedores ativos de QUALQUER área da unidade da OS (a área da OS não muda).
                        Text("Mantenedores ativos de todas as áreas da unidade. A OS vai aparecer em \"Minhas OS\" do escolhido.",
                            style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        OutlinedTextField(busca, { busca = it }, label = { Text("Buscar por nome ou área") }, singleLine = true,
                            modifier = Modifier.fillMaxWidth().padding(vertical = 8.dp))
                        val termo = semAcentoBusca(busca)
                        os.mantenedoresDisponiveis.filter { termo.isEmpty() || semAcentoBusca(textoBusca(it)).contains(termo) }.forEach { m ->
                            OutlinedButton(
                                onClick = { escolher = false; aoAdicionar(m.id) },
                                modifier = Modifier.fillMaxWidth().padding(vertical = 3.dp), shape = MaterialTheme.shapes.medium,
                            ) {
                                Column(Modifier.fillMaxWidth()) {
                                    Text(m.nome)
                                    m.areas?.let { Text(it, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant) }
                                }
                            }
                        }
                    }
                }
            },
            confirmButton = { TextButton(onClick = { escolher = false }) { Text("Fechar") } },
        )
    }
    motivo?.let { t ->
        AlertDialog(
            onDismissRequest = { motivo = null },
            title = { Text("Não pode ser removido") },
            text = { Text(t) },
            confirmButton = { TextButton(onClick = { motivo = null }) { Text("OK") } },
        )
    }
    remover?.let { m ->
        AlertDialog(
            onDismissRequest = { remover = null },
            title = { Text("Remover ${m.nome}?") },
            text = { Text("${m.nome} ainda não apontou horas nesta OS e sai dela (deixa de aparecer em \"Minhas OS\" dele).") },
            confirmButton = {
                TextButton(onClick = { remover = null; aoRemover(m.id) }) { Text("Remover", color = CoresOee.atual.erro) }
            },
            dismissButton = { TextButton(onClick = { remover = null }) { Text("Voltar") } },
        )
    }
}

/**
 * Mantenedores na tela TRAVADA do cronômetro: incluir (ou remover quem não apontou) sem precisar encerrar o apontamento.
 */
@Composable
fun MantenedoresDaOs(repositorio: RepositorioOs, osId: Int) {
    var os by remember { mutableStateOf<OsApp?>(null) }
    var erro by remember { mutableStateOf<String?>(null) }
    var ocupado by remember { mutableStateOf(false) }
    val escopo = rememberCoroutineScope()
    fun executar(bloco: suspend () -> OsApp) {
        escopo.launch {
            ocupado = true
            try {
                os = bloco()
                erro = null
            } catch (e: ErroApi) {
                erro = e.message
            } finally {
                ocupado = false
            }
        }
    }
    LaunchedEffect(osId) { executar { repositorio.detalhe(osId) } }
    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
        Text("MANTENEDORES DA OS", style = MaterialTheme.typography.labelSmall, color = CoresOee.atual.heroiSuave)
        if (erro != null) Aviso(erro!!, Situacao.ERRO)
        os?.let { d ->
            CartaoMantenedores(d, ocupado, aoAdicionar = { id -> executar { repositorio.adicionarMantenedor(osId, id) } },
                aoRemover = { id -> executar { repositorio.removerMantenedor(osId, id) } })
        }
    }
}

/** Texto da busca do "Adicionar mantenedor": nome + áreas. */
private fun textoBusca(x: MantenedorOs) = x.nome + " " + (x.areas ?: "")

private fun semAcentoBusca(t: String): String =
    java.text.Normalizer.normalize(t.trim().lowercase(), java.text.Normalizer.Form.NFD).replace(Regex("\\p{Mn}+"), "")
