package br.com.alumbra.oee.maquinas

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Edit
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.Send
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextDecoration
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import br.com.alumbra.oee.R
import br.com.alumbra.oee.api.ErroApi
import br.com.alumbra.oee.ui.Aviso
import br.com.alumbra.oee.ui.BarraTopo
import br.com.alumbra.oee.ui.BotaoPrincipal
import br.com.alumbra.oee.ui.Cartao
import br.com.alumbra.oee.ui.CoresOee
import br.com.alumbra.oee.ui.IconeRedondo
import br.com.alumbra.oee.ui.Selo
import br.com.alumbra.oee.ui.Situacao
import br.com.alumbra.oee.ui.TituloSecao
import kotlinx.coroutines.launch
import java.text.NumberFormat
import java.text.SimpleDateFormat
import java.time.OffsetDateTime
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.util.Date
import java.util.Locale

/**
 * "Apontar consumo" (botão na tela da máquina; antes o papel "Requisição de Material"). Os produtos já vêm do empenho
 * da OP atual da máquina: o operador só digita as quantidades (kg) do turno — material, master, aditivo e moído — e as
 * saídas (descarte, moído e sobra final). Responsável = quem está logado, data = agora, turno = pelo horário (o
 * portal decide). Abas Apontar · Resumo (por produto: turnos − descarte − moído − sobra) · Histórico (excluir não
 * apaga). Grava só com rede (regra do portal: App\Services\ConsumoMateriais).
 */
@Composable
fun TelaConsumo(
    repositorio: RepositorioMaquinas,
    maquinaId: Int,
    maquinaNome: String,
    aoVoltar: () -> Unit,
    aoPerderAcesso: (String) -> Unit,
) {
    val escopo = rememberCoroutineScope()
    var dados by remember { mutableStateOf<PainelConsumo?>(null) }
    var erro by remember { mutableStateOf<String?>(null) }
    var form by remember { mutableStateOf<Map<String, FormProdutoConsumo>>(emptyMap()) }
    var observacao by remember { mutableStateOf("") }
    var aba by remember { mutableIntStateOf(0) }
    /** Apontamento em edição (o formulário da aba Apontar foi preenchido com ele); null = apontamento novo. */
    var editando by remember { mutableStateOf<ApontamentoConsumo?>(null) }
    var confirmarGravar by remember { mutableStateOf(false) }
    var excluir by remember { mutableStateOf<ApontamentoConsumo?>(null) }
    var ocupado by remember { mutableStateOf(false) }
    var erroAcao by remember { mutableStateOf<String?>(null) }
    var aviso by remember { mutableStateOf<String?>(null) }
    var recarregar by remember { mutableIntStateOf(0) }

    LaunchedEffect(maquinaId, recarregar) {
        try {
            dados = repositorio.consumos(maquinaId)
            erro = null
        } catch (e: ErroApi) {
            if (e.semAcesso) aoPerderAcesso(e.message ?: "") else erro = e.message
        }
    }

    fun executar(acao: suspend () -> PainelConsumo, depois: () -> Unit) {
        ocupado = true
        erroAcao = null
        escopo.launch {
            try {
                dados = acao()
                depois()
            } catch (e: ErroApi) {
                if (e.semAcesso) aoPerderAcesso(e.message ?: "") else erroAcao = e.message
            } finally {
                ocupado = false
            }
        }
    }

    fun limparFormulario() {
        form = emptyMap()
        observacao = ""
        editando = null
    }

    ConteudoConsumo(
        maquinaNome = maquinaNome,
        dados = dados,
        erro = erro,
        form = form,
        observacao = observacao,
        aba = aba,
        aoMudarAba = { aba = it },
        aoMudarProduto = { produto, f -> form = form + (produto to f); erroAcao = null; aviso = null },
        aoMudarObservacao = { observacao = it.take(500) },
        erroAcao = if (confirmarGravar || excluir != null) null else erroAcao,
        aviso = aviso,
        aoGravar = { confirmarGravar = true },
        aoExcluir = { excluir = it; erroAcao = null },
        aoVoltar = aoVoltar,
        aoAtualizar = { recarregar++ },
        editando = editando,
        aoEditar = { a ->
            editando = a
            form = formDe(a)
            observacao = a.observacao.orEmpty()
            erroAcao = null
            aviso = null
            aba = 0
        },
        aoCancelarEdicao = { limparFormulario(); erroAcao = null },
    )

    val d = dados
    if (confirmarGravar && d != null) {
        val preenchidos = form.filterValues { !it.vazio }
        val emEdicao = editando
        Confirmacao(
            titulo = if (emEdicao != null) "Salvar as alterações" else "Confirmar o consumo",
            texto = (
                if (emEdicao != null) {
                    "Alterar o apontamento de ${emEdicao.apontadoEm?.let { dataHoraConsumo(it) } ?: "—"} (${turnoTexto(emEdicao.turno)})? " +
                        "As quantidades abaixo substituem as gravadas.\n\n"
                } else {
                    "Gravar ${preenchidos.size} ${if (preenchidos.size == 1) "produto" else "produtos"} na OP ${d.opNumero ?: "—"} " +
                        "(${turnoTexto(d.turnoAgora)}), em nome de ${d.responsavel}?\n\n"
                }
                ) + preenchidos.entries.joinToString("\n") { (p, f) -> "• $p: consumo ${kg(f.consumoTurno)} · saídas ${kg(f.saidas)}" },
            botao = if (emEdicao != null) "Sim, salvar" else "Sim, gravar",
            situacao = Situacao.OK,
            ocupado = ocupado,
            erro = erroAcao,
            aoConfirmar = {
                if (emEdicao != null) {
                    executar({ repositorio.editarConsumo(emEdicao.id, form, observacao) }) {
                        confirmarGravar = false
                        limparFormulario()
                        aviso = "Apontamento alterado."
                    }
                } else {
                    executar({ repositorio.apontarConsumo(maquinaId, form, observacao) }) {
                        confirmarGravar = false
                        limparFormulario()
                        aviso = "Consumo gravado. Veja o total na aba Resumo."
                    }
                }
            },
            aoCancelar = { if (!ocupado) confirmarGravar = false },
        )
    }
    excluir?.let { a ->
        Confirmacao(
            titulo = "Excluir este apontamento?",
            texto = "Apontamento de ${a.apontadoEm?.let { dataHoraConsumo(it) } ?: "—"} (${turnoTexto(a.turno)}). Ele sai do resumo e " +
                "continua no histórico como \"Excluído por você\".",
            botao = "Sim, excluir",
            situacao = Situacao.ERRO,
            ocupado = ocupado,
            erro = erroAcao,
            aoConfirmar = {
                executar({ repositorio.excluirConsumo(a.id) }) {
                    if (editando?.id == a.id) limparFormulario()
                    excluir = null
                    aviso = "Apontamento excluído."
                }
            },
            aoCancelar = { if (!ocupado) excluir = null },
        )
    }
}

@Composable
fun ConteudoConsumo(
    maquinaNome: String,
    dados: PainelConsumo?,
    erro: String?,
    form: Map<String, FormProdutoConsumo>,
    observacao: String,
    aba: Int,
    aoMudarAba: (Int) -> Unit,
    aoMudarProduto: (String, FormProdutoConsumo) -> Unit,
    aoMudarObservacao: (String) -> Unit,
    erroAcao: String?,
    aviso: String?,
    aoGravar: () -> Unit,
    aoExcluir: (ApontamentoConsumo) -> Unit,
    aoVoltar: () -> Unit,
    aoAtualizar: () -> Unit,
    agora: Long = System.currentTimeMillis(),
    editando: ApontamentoConsumo? = null,
    aoEditar: (ApontamentoConsumo) -> Unit = {},
    aoCancelarEdicao: () -> Unit = {},
) {
    Column(Modifier.fillMaxSize().background(MaterialTheme.colorScheme.background)) {
        BarraTopo(
            titulo = "Apontar consumo",
            subtitulo = listOfNotNull(maquinaNome, dados?.opNumero?.let { "OP $it" }).joinToString(" · "),
            aoVoltar = aoVoltar,
        ) {
            IconButton(onClick = aoAtualizar) { Icon(Icons.Filled.Refresh, "Atualizar", tint = CoresOee.atual.heroiTexto) }
        }
        if (dados == null) {
            Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                if (erro != null) Aviso(erro, Situacao.ERRO, Modifier.padding(16.dp)) else CircularProgressIndicator()
            }
            return
        }
        Column(
            Modifier.verticalScroll(rememberScrollState()).padding(16.dp).navigationBarsPadding(),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            CartaoQuemQuando(dados, agora)
            if (dados.opId == null) {
                Aviso("A máquina está sem ordem de produção. Informe a OP na tela da máquina para apontar o consumo.", Situacao.ALERTA)
                return@Column
            }
            val ativos = dados.apontamentos.count { !it.excluido }
            AbasConsumo(
                listOf(if (editando != null) "Editar" else "Apontar", "Resumo", "Histórico" + if (ativos > 0) " ($ativos)" else ""),
                aba,
                aoMudarAba,
            )
            when (aba) {
                0 -> AbaApontar(dados, form, observacao, aoMudarProduto, aoMudarObservacao, erroAcao, aviso, aoGravar, editando, aoCancelarEdicao)
                1 -> AbaResumo(dados)
                else -> AbaHistorico(dados, aoExcluir, aoEditar)
            }
        }
    }
}

/** Responsável, data e turno: nada disso é digitado. */
@Composable
private fun CartaoQuemQuando(dados: PainelConsumo, agora: Long) {
    Cartao(preenchimento = PaddingValues(16.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            IconeRedondo(recurso = R.drawable.ic_consumo, tamanho = 46.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(dados.opNumero?.let { "OP $it" } ?: "Sem OP", style = MaterialTheme.typography.titleMedium)
                Text(
                    listOfNotNull(dados.opProduto, "${dados.produtos.size} ${if (dados.produtos.size == 1) "produto" else "produtos"} no empenho")
                        .joinToString(" · "),
                    style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
            }
        }
        Spacer(Modifier.height(12.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            InfoFixa("Responsável", dados.responsavel.split(" ").first(), Modifier.weight(1.2f))
            InfoFixa("Data " + SimpleDateFormat("dd/MM", Locale("pt", "BR")).format(Date(agora)), SimpleDateFormat("HH:mm", Locale("pt", "BR")).format(Date(agora)), Modifier.weight(1f))
            InfoFixa("Turno", dados.turnoAgora?.let { "${it}º turno" } ?: "Fora", Modifier.weight(1f), destaque = true)
        }
        Text(
            "Preenchidos sozinhos: quem está logado, a hora de agora e o turno da máquina nesse horário.",
            style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
            modifier = Modifier.padding(top = 8.dp),
        )
    }
}

@Composable
private fun InfoFixa(rotulo: String, valor: String, modifier: Modifier, destaque: Boolean = false) {
    val cor = if (destaque) MaterialTheme.colorScheme.onPrimaryContainer else MaterialTheme.colorScheme.onSurface
    Column(
        modifier.clip(MaterialTheme.shapes.small)
            .background(if (destaque) MaterialTheme.colorScheme.primaryContainer else MaterialTheme.colorScheme.surfaceVariant)
            .padding(horizontal = 10.dp, vertical = 8.dp),
    ) {
        Text(rotulo.uppercase(), style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant, maxLines = 1)
        Text(valor, style = MaterialTheme.typography.titleMedium, color = cor, maxLines = 1, overflow = TextOverflow.Ellipsis)
    }
}

/** Abas em pílulas (Apontar · Resumo · Histórico). */
@Composable
private fun AbasConsumo(rotulos: List<String>, selecionada: Int, aoMudar: (Int) -> Unit) {
    Row(
        Modifier.fillMaxWidth().clip(CircleShape).background(MaterialTheme.colorScheme.surfaceVariant).padding(4.dp),
        horizontalArrangement = Arrangement.spacedBy(4.dp),
    ) {
        rotulos.forEachIndexed { i, rotulo ->
            val ativa = i == selecionada
            Box(
                Modifier.weight(1f).height(42.dp).clip(CircleShape)
                    .background(if (ativa) MaterialTheme.colorScheme.primary else Color.Transparent)
                    .clickable { aoMudar(i) },
                contentAlignment = Alignment.Center,
            ) {
                Text(
                    rotulo, style = MaterialTheme.typography.labelLarge, maxLines = 1,
                    color = if (ativa) MaterialTheme.colorScheme.onPrimary else MaterialTheme.colorScheme.onSurfaceVariant,
                )
            }
        }
    }
}

@Composable
private fun AbaApontar(
    dados: PainelConsumo,
    form: Map<String, FormProdutoConsumo>,
    observacao: String,
    aoMudarProduto: (String, FormProdutoConsumo) -> Unit,
    aoMudarObservacao: (String) -> Unit,
    erroAcao: String?,
    aviso: String?,
    aoGravar: () -> Unit,
    editando: ApontamentoConsumo?,
    aoCancelarEdicao: () -> Unit,
) {
    // Produtos do formulário: o empenho da OP + (editando) os que o apontamento já tem, mesmo fora do empenho.
    val produtos = dados.produtos + (editando?.itens.orEmpty()
        .filter { i -> dados.produtos.none { it.produto == i.produto } }
        .map { ProdutoConsumo(it.produto, it.descricao, null, 0.0, 0.0) })
    if (produtos.isEmpty()) {
        Aviso("A OP ${dados.opNumero} não tem empenho de materiais no Protheus. Não há o que apontar.", Situacao.ALERTA)
        return
    }
    if (aviso != null) Aviso(aviso, Situacao.OK)
    if (editando != null) {
        Cartao(preenchimento = PaddingValues(16.dp)) {
            Aviso(
                "As quantidades abaixo substituem as gravadas; produto deixado em branco sai do apontamento. Turno, data e " +
                    "responsável não mudam.",
                Situacao.ALERTA,
                titulo = "Editando o apontamento de ${editando.apontadoEm?.let { dataHoraConsumo(it) } ?: "—"} (${turnoTexto(editando.turno)})",
            )
            TextButton(onClick = aoCancelarEdicao, modifier = Modifier.align(Alignment.End)) { Text("Cancelar edição") }
        }
    }
    produtos.forEach { p ->
        CartaoProdutoConsumo(p, form[p.produto] ?: FormProdutoConsumo(), if (editando != null) editando.turno else dados.turnoAgora) { aoMudarProduto(p.produto, it) }
    }
    Cartao(preenchimento = PaddingValues(16.dp)) {
        Text("Observação", style = MaterialTheme.typography.titleMedium)
        Spacer(Modifier.height(8.dp))
        OutlinedTextField(
            value = observacao,
            onValueChange = aoMudarObservacao,
            placeholder = { Text("Opcional: troca de lote, material úmido, etc.") },
            modifier = Modifier.fillMaxWidth(),
            minLines = 2,
            shape = MaterialTheme.shapes.medium,
        )
    }
    if (erroAcao != null) Aviso(erroAcao, Situacao.ERRO)
    val preenchidos = form.values.count { !it.vazio }
    val total = form.values.sumOf { it.consumoTurno }
    BotaoPrincipal(
        texto = when {
            preenchidos == 0 -> "Informe as quantidades"
            editando != null -> "Salvar alterações · ${kg(total)}"
            else -> "Gravar consumo · ${kg(total)}"
        },
        aoTocar = aoGravar,
        habilitado = preenchidos > 0,
        vetor = Icons.Filled.Send,
    )
    Text(
        "Gravar e excluir precisam de conexão com o portal.", style = MaterialTheme.typography.labelSmall,
        color = MaterialTheme.colorScheme.onSurfaceVariant, textAlign = TextAlign.Center, modifier = Modifier.fillMaxWidth(),
    )
}

/** Um produto do empenho: consumo do turno (material, master, aditivo, moído) e saídas, em kg. */
@Composable
private fun CartaoProdutoConsumo(p: ProdutoConsumo, f: FormProdutoConsumo, turno: Int?, aoMudar: (FormProdutoConsumo) -> Unit) {
    Cartao(preenchimento = PaddingValues(16.dp)) {
        Row(verticalAlignment = Alignment.Top) {
            Column(Modifier.weight(1f)) {
                Text(p.descricao ?: p.produto, style = MaterialTheme.typography.titleMedium, maxLines = 2, overflow = TextOverflow.Ellipsis)
                Text(
                    listOfNotNull(p.produto, p.um).joinToString(" · ") + " · empenho ${qtdConsumo(p.saldo)} de ${qtdConsumo(p.empenhado)}",
                    style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
            }
            if (!f.vazio) Selo(kg(f.consumoTurno - f.saidas), Situacao.OK)
        }
        Spacer(Modifier.height(12.dp))
        RotuloBloco("Consumo do ${turno?.let { "${it}º turno" } ?: "turno"}")
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            CampoKg("Material", f.material, Modifier.weight(1f)) { aoMudar(f.copy(material = it)) }
            CampoKg("Master", f.master, Modifier.weight(1f)) { aoMudar(f.copy(master = it)) }
        }
        Spacer(Modifier.height(8.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            CampoKg("Aditivo", f.aditivo, Modifier.weight(1f)) { aoMudar(f.copy(aditivo = it)) }
            CampoKg("Moído", f.moido, Modifier.weight(1f)) { aoMudar(f.copy(moido = it)) }
        }
        Spacer(Modifier.height(14.dp))
        RotuloBloco("Saídas")
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            CampoKg("Descarte", f.descarte, Modifier.weight(1f)) { aoMudar(f.copy(descarte = it)) }
            CampoKg("Moído", f.moidoGerado, Modifier.weight(1f)) { aoMudar(f.copy(moidoGerado = it)) }
            CampoKg("Sobra final", f.sobraFinal, Modifier.weight(1f)) { aoMudar(f.copy(sobraFinal = it)) }
        }
        if (!f.vazio) {
            HorizontalDivider(Modifier.padding(top = 12.dp, bottom = 8.dp), color = CoresOee.atual.borda)
            Row {
                Text("Consumo ${kg(f.consumoTurno)} − saídas ${kg(f.saidas)}", style = MaterialTheme.typography.bodyMedium,
                    color = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.weight(1f))
                Text("= ${kg(f.consumoTurno - f.saidas)}", style = MaterialTheme.typography.titleMedium, color = MaterialTheme.colorScheme.primary)
            }
        }
    }
}

@Composable
private fun RotuloBloco(texto: String) {
    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(bottom = 6.dp)) {
        Box(Modifier.size(width = 3.dp, height = 14.dp).clip(CircleShape).background(MaterialTheme.colorScheme.primary))
        Spacer(Modifier.width(8.dp))
        Text(texto.uppercase(), style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
    }
}

@Composable
private fun CampoKg(rotulo: String, valor: String, modifier: Modifier, aoMudar: (String) -> Unit) {
    OutlinedTextField(
        value = valor,
        onValueChange = { t -> aoMudar(t.filter { it.isDigit() || it == ',' || it == '.' }.take(10)) },
        label = { Text(rotulo, maxLines = 1) },
        suffix = { Text("kg", style = MaterialTheme.typography.labelSmall) },
        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
        singleLine = true,
        textStyle = MaterialTheme.typography.titleMedium.copy(textAlign = TextAlign.End),
        isError = valor.isNotBlank() && numeroConsumo(valor) == null,
        modifier = modifier,
        shape = MaterialTheme.shapes.medium,
    )
}

/** Resumo por produto: (turno 1 + turno 2) − descarte − moído − sobra final, e o envio ao Protheus (em breve). */
@Composable
private fun AbaResumo(dados: PainelConsumo) {
    val comMovimento = dados.resumo.filter { it.apontamentos > 0 }
    if (comMovimento.isEmpty()) {
        Aviso("Nenhum consumo apontado nesta OP e máquina ainda.", Situacao.NEUTRA)
    }
    comMovimento.forEach { r -> CartaoResumo(r) }
    if (comMovimento.isNotEmpty()) {
        Text(
            "Conta: (1º turno + 2º turno) − descarte − moído − sobra final. Só os apontamentos não excluídos desta máquina na OP.",
            style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
        )
    }
    // O envio ao Protheus é aprovado no portal (tela da OP › Consumo manual), não no app.
    Aviso(
        "O envio ao Protheus é aprovado no portal, na tela da OP (aba Consumo manual). Depois de aprovado, o apontamento " +
            "não pode mais ser editado nem excluído.",
        Situacao.NEUTRA,
    )
}

@Composable
private fun CartaoResumo(r: ResumoConsumo) {
    Cartao(preenchimento = PaddingValues(16.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) {
                Text(r.descricao ?: r.produto, style = MaterialTheme.typography.titleMedium, maxLines = 2, overflow = TextOverflow.Ellipsis)
                Text("${r.produto} · ${r.apontamentos} ${if (r.apontamentos == 1) "apontamento" else "apontamentos"}",
                    style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
            Column(horizontalAlignment = Alignment.End) {
                Text("LÍQUIDO", style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                Text(kg(r.liquido), style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.Bold,
                    color = if (r.liquido < 0) CoresOee.atual.erro else MaterialTheme.colorScheme.primary)
            }
        }
        Spacer(Modifier.height(10.dp))
        LinhaConta("1º turno", "+", r.turno1)
        LinhaConta("2º turno", "+", r.turno2)
        if (r.outros > 0) LinhaConta("Outros turnos", "+", r.outros)
        HorizontalDivider(Modifier.padding(vertical = 4.dp), color = CoresOee.atual.borda)
        LinhaConta("Descarte", "−", r.descarte)
        LinhaConta("Moído", "−", r.moidoGerado)
        LinhaConta("Sobra final", "−", r.sobraFinal)
        HorizontalDivider(Modifier.padding(vertical = 4.dp), color = CoresOee.atual.borda)
        LinhaConta("Consumo líquido", "=", r.liquido, destaque = true)
        if (r.liquido < 0) {
            Spacer(Modifier.height(6.dp))
            Aviso("As saídas passaram do consumo: confira os valores apontados.", Situacao.ALERTA)
        }
    }
}

@Composable
private fun LinhaConta(rotulo: String, sinal: String, valor: Double, destaque: Boolean = false) {
    val estilo = if (destaque) MaterialTheme.typography.titleMedium else MaterialTheme.typography.bodyLarge
    val cor = when {
        destaque -> MaterialTheme.colorScheme.primary
        valor == 0.0 -> MaterialTheme.colorScheme.onSurfaceVariant
        else -> MaterialTheme.colorScheme.onSurface
    }
    Row(Modifier.fillMaxWidth().padding(vertical = 3.dp), verticalAlignment = Alignment.CenterVertically) {
        Text(sinal, style = estilo, color = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.width(20.dp))
        Text(rotulo, style = estilo, color = if (destaque) cor else MaterialTheme.colorScheme.onSurface, modifier = Modifier.weight(1f))
        Text(kg(valor), style = estilo, color = cor, fontWeight = if (destaque) FontWeight.Bold else FontWeight.Normal)
    }
}

@Composable
private fun AbaHistorico(dados: PainelConsumo, aoExcluir: (ApontamentoConsumo) -> Unit, aoEditar: (ApontamentoConsumo) -> Unit) {
    TituloSecao("Apontamentos desta máquina na OP")
    if (dados.apontamentos.isEmpty()) {
        Text("Nenhum apontamento ainda.", color = MaterialTheme.colorScheme.onSurfaceVariant)
    }
    dados.apontamentos.forEach { a ->
        val apagado = a.excluido
        val risco = if (apagado) TextDecoration.LineThrough else null
        val corTexto = if (apagado) MaterialTheme.colorScheme.onSurfaceVariant else MaterialTheme.colorScheme.onSurface
        Cartao(preenchimento = PaddingValues(14.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f)) {
                    Text(a.apontadoEm?.let { dataHoraConsumo(it) } ?: "—", style = MaterialTheme.typography.titleMedium,
                        color = corTexto, textDecoration = risco)
                    Text("${turnoTexto(a.turno)} · ${a.criadoPor ?: "—"}", style = MaterialTheme.typography.bodySmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant, textDecoration = risco)
                }
                when {
                    apagado -> Selo("Excluído", Situacao.ERRO)
                    a.editavel -> Selo("Pendente", Situacao.ALERTA)
                    else -> Selo(if (a.statusProtheus == "enviado") "Enviado" else "Aprovado", Situacao.OK)
                }
            }
            if (!apagado && a.editavel) {
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.End) {
                    TextButton(onClick = { aoEditar(a) }) {
                        Icon(Icons.Filled.Edit, null, Modifier.size(18.dp))
                        Spacer(Modifier.width(4.dp))
                        Text("Editar")
                    }
                    TextButton(onClick = { aoExcluir(a) }) { Text("Excluir", color = CoresOee.atual.erro) }
                }
            }
            HorizontalDivider(Modifier.padding(vertical = 8.dp), color = CoresOee.atual.borda)
            a.itens.forEach { i ->
                Row(Modifier.fillMaxWidth().padding(vertical = 2.dp)) {
                    Text(i.descricao ?: i.produto, style = MaterialTheme.typography.bodyMedium, color = corTexto,
                        maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f), textDecoration = risco)
                    Text(kg(i.consumoTurno - i.descarte - i.moidoGerado - i.sobraFinal), style = MaterialTheme.typography.bodyMedium,
                        fontWeight = FontWeight.SemiBold, color = corTexto, textDecoration = risco)
                }
                Text(
                    listOf("material" to i.material, "master" to i.master, "aditivo" to i.aditivo, "moído" to i.moido,
                        "descarte" to -i.descarte, "moído gerado" to -i.moidoGerado, "sobra" to -i.sobraFinal)
                        .filter { it.second != 0.0 }.joinToString(" · ") { "${it.first} ${qtdConsumo(it.second)}" },
                    style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant, textDecoration = risco,
                )
            }
            a.observacao?.let { Text(it, style = MaterialTheme.typography.bodySmall, color = corTexto, modifier = Modifier.padding(top = 6.dp)) }
            if (a.editadoPor != null) {
                Text("Editado por ${a.editadoPor}${a.editadoEm?.let { " em ${dataHoraConsumo(it)}" } ?: ""}",
                    style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.padding(top = 6.dp))
            }
            if (!apagado && !a.editavel) {
                Text("${a.statusTexto}${a.aprovadoPor?.let { " por $it" } ?: ""} — não pode mais ser alterado.",
                    style = MaterialTheme.typography.labelSmall, color = CoresOee.atual.ok, modifier = Modifier.padding(top = 6.dp))
            }
            if (apagado) {
                Text("Excluído por ${a.excluidoPor ?: "—"}${a.excluidoEm?.let { " em ${dataHoraConsumo(it)}" } ?: ""}",
                    style = MaterialTheme.typography.labelMedium, fontWeight = FontWeight.SemiBold, color = CoresOee.atual.erro,
                    modifier = Modifier.padding(top = 6.dp))
            }
        }
    }
}

private val brasilConsumo = Locale("pt", "BR")

internal fun qtdConsumo(v: Double): String =
    NumberFormat.getNumberInstance(brasilConsumo).apply { maximumFractionDigits = 3 }.format(v)

internal fun kg(v: Double): String = "${qtdConsumo(v)} kg"

internal fun turnoTexto(turno: Int?): String = turno?.let { "${it}º turno" } ?: "fora de turno"

private fun dataHoraConsumo(iso: String) = runCatching {
    OffsetDateTime.parse(iso).atZoneSameInstant(ZoneId.of("America/Sao_Paulo")).format(DateTimeFormatter.ofPattern("dd/MM HH:mm"))
}.getOrDefault(iso)

