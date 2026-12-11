package br.com.alumbra.oee.maquinas

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.background
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Search
import androidx.compose.material.icons.filled.Warning
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.FilledTonalButton
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import br.com.alumbra.oee.R
import br.com.alumbra.oee.api.ErroApi
import br.com.alumbra.oee.ui.Aviso
import br.com.alumbra.oee.ui.BotaoPrincipal
import br.com.alumbra.oee.ui.CoresOee
import br.com.alumbra.oee.ui.Situacao
import br.com.alumbra.oee.ui.corDaLegenda
import com.google.mlkit.vision.codescanner.GmsBarcodeScanning
import kotlinx.coroutines.delay

/**
 * Janela dos diálogos da máquina, desenhada por cima da tela (escurece o fundo e bloqueia os toques nele).
 * Obrigatória = não fecha tocando fora nem com o botão voltar.
 */
@Composable
internal fun JanelaMaquina(
    obrigatorio: Boolean,
    aoFechar: () -> Unit,
    conteudo: @Composable () -> Unit,
) {
    BackHandler(enabled = true) { if (!obrigatorio) aoFechar() }
    Box(
        Modifier
            .fillMaxSize()
            .background(CoresOee.atual.fundoEscurecido)
            .clickable(interactionSource = remember { MutableInteractionSource() }, indication = null) {
                if (!obrigatorio) aoFechar()
            }
            .statusBarsPadding()
            .navigationBarsPadding()
            .imePadding()
            .padding(horizontal = 14.dp, vertical = 20.dp),
        contentAlignment = Alignment.Center,
    ) {
        Surface(
            Modifier
                .fillMaxWidth()
                .clickable(interactionSource = remember { MutableInteractionSource() }, indication = null) {},
            shape = MaterialTheme.shapes.large,
            color = MaterialTheme.colorScheme.surface,
            shadowElevation = 8.dp,
        ) { conteudo() }
    }
}

@Composable
internal fun CabecalhoDialogo(titulo: String, detalhe: String?, situacao: Situacao) {
    val c = CoresOee.atual
    val (cor, fundo) = when (situacao) {
        Situacao.ERRO -> c.erro to c.erroSuave
        Situacao.ALERTA -> c.alerta to c.alertaSuave
        else -> MaterialTheme.colorScheme.primary to MaterialTheme.colorScheme.primaryContainer
    }
    Row(Modifier.fillMaxWidth().background(fundo).padding(18.dp), verticalAlignment = Alignment.CenterVertically) {
        if (situacao != Situacao.OK) {
            Icon(Icons.Filled.Warning, null, tint = cor, modifier = Modifier.size(30.dp))
            Spacer(Modifier.width(12.dp))
        }
        Column {
            Text(titulo, style = MaterialTheme.typography.titleLarge, color = cor)
            if (detalhe != null) Text(detalhe, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurface)
        }
    }
}

/**
 * Parada 98 (sem motivo): obriga escolher uma legenda do tipo parada para AQUELE apontamento. Com [buscarOperadores]
 * (portal com operador responsável), mostra o campo opcional do operador: vazio = regra automática (sem `operador_id`).
 */
@Composable
fun DialogoMotivo(
    apontamento: ApontamentoApp,
    legendas: List<LegendaApp>,
    pendentes: Int,
    ocupado: Boolean,
    erro: String?,
    buscarOperadores: BuscarOperadores? = null,
    /** Operador responsável da máquina agora (etiqueta "atual" na lista). */
    operadorAtualId: Int? = null,
    aoConfirmar: (legendaId: Int, operadorId: Int?) -> Unit,
) {
    var escolhida by remember(apontamento.id) { mutableStateOf<Int?>(null) }
    var operador by remember(apontamento.id) { mutableStateOf<OperadorApp?>(null) }
    var escolhendoOperador by remember(apontamento.id) { mutableStateOf(false) }
    // Obrigatória; na lista de operadores, voltar (ou tocar fora) só volta para a escolha do motivo.
    JanelaMaquina(obrigatorio = !escolhendoOperador, aoFechar = { escolhendoOperador = false }) {
        Column {
            if (escolhendoOperador && buscarOperadores != null) {
                SeletorOperadorOpcional(
                    buscar = buscarOperadores,
                    escolhido = operador,
                    atualId = operadorAtualId,
                    aoEscolher = { operador = it; escolhendoOperador = false },
                    aoVoltar = { escolhendoOperador = false },
                )
                return@Column
            }
            CabecalhoDialogo(
                titulo = "Máquina parada sem motivo",
                detalhe = "Desde ${apontamento.dia ?: ""} ${apontamento.inicio ?: ""}" +
                    (apontamento.fim?.let { " até $it" } ?: " (em andamento)") +
                    " · ${formatarMinutos(apontamento.minutos)}" +
                    if (pendentes > 1) "\n$pendentes paradas aguardando motivo" else "",
                situacao = Situacao.ERRO,
            )
            Text(
                "Escolha o motivo da parada:",
                style = MaterialTheme.typography.titleMedium,
                modifier = Modifier.padding(start = 18.dp, end = 18.dp, top = 16.dp, bottom = 8.dp),
            )
            LazyColumn(
                Modifier.weight(1f, fill = false).heightIn(max = 360.dp),
                contentPadding = PaddingValues(horizontal = 14.dp),
                verticalArrangement = Arrangement.spacedBy(8.dp),
            ) {
                items(legendas, key = { it.id }) { l ->
                    val marcada = escolhida == l.id
                    val cor = corDaLegenda(l.cor, MaterialTheme.colorScheme.outline)
                    Row(
                        Modifier
                            .fillMaxWidth()
                            .clip(MaterialTheme.shapes.medium)
                            .background(if (marcada) MaterialTheme.colorScheme.primaryContainer else MaterialTheme.colorScheme.surfaceVariant)
                            .border(
                                2.dp,
                                if (marcada) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.surfaceVariant,
                                MaterialTheme.shapes.medium,
                            )
                            .clickable { escolhida = l.id }
                            .padding(horizontal = 14.dp, vertical = 14.dp),
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Box(Modifier.size(18.dp).clip(CircleShape).background(cor))
                        Spacer(Modifier.width(12.dp))
                        Text(l.codigo, style = MaterialTheme.typography.titleMedium, modifier = Modifier.width(56.dp))
                        Text(l.descricao, style = MaterialTheme.typography.bodyLarge, modifier = Modifier.weight(1f))
                    }
                }
            }
            if (legendas.isEmpty()) {
                Aviso("Nenhuma legenda de parada cadastrada no portal.", Situacao.ALERTA, Modifier.padding(horizontal = 14.dp))
            }
            Column(Modifier.padding(14.dp)) {
                if (buscarOperadores != null) {
                    CampoOperadorOpcional(
                        escolhido = operador,
                        habilitado = !ocupado,
                        aoEscolher = { escolhendoOperador = true },
                        aoLimpar = { operador = null },
                    )
                    Spacer(Modifier.height(12.dp))
                }
                if (erro != null) {
                    Aviso(erro, Situacao.ERRO)
                    Spacer(Modifier.height(10.dp))
                }
                BotaoPrincipal(
                    texto = "Confirmar motivo",
                    aoTocar = { escolhida?.let { aoConfirmar(it, operador?.id) } },
                    habilitado = escolhida != null,
                    carregando = ocupado,
                )
            }
        }
    }
}

/**
 * Escolher a OP da máquina: busca pelo número/produto ou leitura do código de barras. Com [buscarOperadores], mostra
 * o campo opcional "Operador responsável" (vazio = regra automática; o app só manda `operador_id` se escolhido).
 */
@Composable
fun DialogoOp(
    repositorio: RepositorioMaquinas,
    obrigatorio: Boolean,
    opAtual: String?,
    ocupado: Boolean,
    erro: String?,
    aoConfirmar: (numero: String, modo: String, operadorId: Int?) -> Unit,
    aoFechar: () -> Unit,
    /** Título/detalhe próprios (ex.: alterar a OP de um apontamento). */
    titulo: String? = null,
    detalheTitulo: String? = null,
    /** false = confirma direto, sem perguntar "apontamento atual × novo" (OP de um apontamento já lançado). */
    perguntarModo: Boolean = true,
    buscarOperadores: BuscarOperadores? = null,
    /** Operador com a etiqueta "atual" na lista (responsável da máquina ou o do apontamento). */
    operadorAtualId: Int? = null,
    /** Linha de informação abaixo do campo do operador (ex.: o operador que o apontamento já tem). */
    informacaoOperador: String? = null,
) {
    val contexto = LocalContext.current
    // Troca (não obrigatória): depois de escolher a OP, pergunta se troca no apontamento atual ou num novo.
    var escolherModo by remember { mutableStateOf<String?>(null) }
    var busca by remember { mutableStateOf("") }
    var ops by remember { mutableStateOf<List<OpResumo>?>(null) }
    var erroBusca by remember { mutableStateOf<String?>(null) }
    var escolhida by remember { mutableStateOf<String?>(null) }
    var buscar by remember { mutableIntStateOf(0) }
    var operador by remember { mutableStateOf<OperadorApp?>(null) }
    var escolhendoOperador by remember { mutableStateOf(false) }

    LaunchedEffect(busca, buscar) {
        delay(400) // espera parar de digitar
        try {
            ops = repositorio.buscarOps(busca)
            erroBusca = null
        } catch (e: ErroApi) {
            erroBusca = e.message
        }
    }

    // Na lista de operadores, voltar (ou tocar fora) só volta para a escolha da OP.
    JanelaMaquina(
        obrigatorio = obrigatorio && !escolhendoOperador,
        aoFechar = { if (escolhendoOperador) escolhendoOperador = false else aoFechar() },
    ) {
        Column {
            if (escolhendoOperador && buscarOperadores != null) {
                SeletorOperadorOpcional(
                    buscar = buscarOperadores,
                    escolhido = operador,
                    atualId = operadorAtualId,
                    aoEscolher = { operador = it; escolhendoOperador = false },
                    aoVoltar = { escolhendoOperador = false },
                )
                return@Column
            }
            CabecalhoDialogo(
                titulo = titulo ?: if (obrigatorio) "Máquina sem ordem de produção" else "Trocar ordem de produção",
                detalhe = detalheTitulo ?: if (obrigatorio) "Informe a OP que está rodando nesta máquina." else "OP atual: ${opAtual ?: "nenhuma"}",
                situacao = if (obrigatorio) Situacao.ALERTA else Situacao.OK,
            )
            Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                OutlinedButton(
                    onClick = {
                        GmsBarcodeScanning.getClient(contexto).startScan()
                            .addOnSuccessListener { codigo ->
                                val lido = codigo.rawValue?.trim().orEmpty()
                                if (lido.isNotEmpty()) {
                                    busca = lido
                                    escolhida = lido
                                }
                            }
                            .addOnFailureListener { erroBusca = "Não foi possível ler o código de barras." }
                    },
                    modifier = Modifier.fillMaxWidth().height(52.dp),
                    shape = MaterialTheme.shapes.medium,
                ) {
                    Icon(painterResource(R.drawable.ic_codigo_barras), null, Modifier.size(22.dp))
                    Spacer(Modifier.width(10.dp))
                    Text("Ler código de barras da OP")
                }
                OutlinedTextField(
                    value = busca,
                    onValueChange = { busca = it; escolhida = null },
                    modifier = Modifier.fillMaxWidth(),
                    placeholder = { Text("Número da OP ou produto") },
                    leadingIcon = { Icon(Icons.Filled.Search, null) },
                    singleLine = true,
                    shape = MaterialTheme.shapes.medium,
                )
                if (erroBusca != null) Aviso(erroBusca!!, Situacao.ERRO)
            }
            LazyColumn(
                Modifier.weight(1f, fill = false).heightIn(max = 300.dp),
                contentPadding = PaddingValues(horizontal = 14.dp),
                verticalArrangement = Arrangement.spacedBy(6.dp),
            ) {
                items(ops.orEmpty(), key = { it.id }) { op ->
                    val marcada = escolhida == op.numero
                    Column(
                        Modifier
                            .fillMaxWidth()
                            .clip(MaterialTheme.shapes.medium)
                            .background(if (marcada) MaterialTheme.colorScheme.primaryContainer else MaterialTheme.colorScheme.surfaceVariant)
                            .border(2.dp, if (marcada) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.surfaceVariant, MaterialTheme.shapes.medium)
                            .clickable { escolhida = op.numero }
                            .padding(12.dp),
                    ) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Text(op.numero, style = MaterialTheme.typography.titleMedium, modifier = Modifier.weight(1f))
                            Text(op.statusRotulo, style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        }
                        Text(
                            listOfNotNull(op.produto, op.descricao).joinToString(" · "),
                            style = MaterialTheme.typography.bodyMedium,
                            color = MaterialTheme.colorScheme.onSurfaceVariant,
                        )
                    }
                }
            }
            if (ops == null && erroBusca == null) {
                CircularProgressIndicator(Modifier.align(Alignment.CenterHorizontally).padding(12.dp))
            } else if (ops?.isEmpty() == true) {
                Text(
                    "Nenhuma OP aberta encontrada.",
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                    modifier = Modifier.fillMaxWidth().padding(12.dp),
                    textAlign = TextAlign.Center,
                )
            }
            Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                if (erro != null) Aviso(erro, Situacao.ERRO)
                val numero = escolherModo
                if (numero != null) {
                    Text("OP $numero. Como lançar?", style = MaterialTheme.typography.titleMedium)
                    operador?.let {
                        Text("Operador responsável: ${it.nome}", style = MaterialTheme.typography.bodyMedium,
                            color = MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                    OutlinedButton(
                        onClick = { aoConfirmar(numero, "atual", operador?.id) },
                        enabled = !ocupado,
                        modifier = Modifier.fillMaxWidth(),
                        shape = MaterialTheme.shapes.medium,
                    ) {
                        Column(Modifier.padding(vertical = 6.dp)) {
                            Text("Trocar no apontamento atual", style = MaterialTheme.typography.titleMedium)
                            Text("Todo o apontamento em andamento passa para a OP nova.", style = MaterialTheme.typography.bodyMedium)
                        }
                    }
                    androidx.compose.material3.Button(
                        onClick = { aoConfirmar(numero, "novo", operador?.id) },
                        enabled = !ocupado,
                        modifier = Modifier.fillMaxWidth(),
                        shape = MaterialTheme.shapes.medium,
                    ) {
                        Column(Modifier.padding(vertical = 6.dp)) {
                            Text("Novo apontamento a partir de agora", style = MaterialTheme.typography.titleMedium)
                            Text("Encerra o atual (com a OP anterior até agora) e começa outro na mesma legenda.",
                                style = MaterialTheme.typography.bodyMedium)
                        }
                    }
                    TextButton(onClick = { escolherModo = null }, enabled = !ocupado, modifier = Modifier.align(Alignment.CenterHorizontally)) {
                        Text("Voltar")
                    }
                } else {
                    if (buscarOperadores != null) {
                        CampoOperadorOpcional(
                            escolhido = operador,
                            habilitado = !ocupado,
                            aoEscolher = { escolhendoOperador = true },
                            aoLimpar = { operador = null },
                            informacao = informacaoOperador,
                            modifier = Modifier.padding(bottom = 4.dp),
                        )
                    }
                    BotaoPrincipal(
                        texto = escolhida?.let { "Confirmar a OP $it" } ?: "Escolha uma OP",
                        // Obrigatória (máquina sem OP): grava no apontamento atual. Troca: pergunta o modo.
                        aoTocar = { escolhida?.let { if (obrigatorio || !perguntarModo) aoConfirmar(it, "atual", operador?.id) else escolherModo = it } },
                        habilitado = escolhida != null,
                        carregando = ocupado,
                    )
                    if (!obrigatorio) {
                        TextButton(onClick = aoFechar, modifier = Modifier.align(Alignment.CenterHorizontally)) { Text("Cancelar") }
                    }
                }
            }
        }
    }
}

/**
 * Indicar o operador responsável da máquina: lista com busca (GET .../operadores?q=), atalho "Eu assumo" quando o
 * usuário logado pode ser o operador e ainda não é, e "Deixar sem responsável" (com confirmação) quando há um.
 */
@Composable
fun DialogoOperador(
    atual: OperadorResponsavel?,
    ocupado: Boolean,
    erro: String?,
    buscar: BuscarOperadores,
    aoIndicar: (usuarioId: Int?) -> Unit,
    aoFechar: () -> Unit,
) {
    var escolhido by remember { mutableStateOf<OperadorApp?>(null) }
    // O próprio usuário (vem na lista com "eu": true quando é operador): guardado para o atalho "Eu assumo".
    var euMesmo by remember { mutableStateOf<OperadorApp?>(null) }
    var confirmarSem by remember { mutableStateOf(false) }

    JanelaMaquina(obrigatorio = ocupado, aoFechar = aoFechar) {
        Column {
            CabecalhoDialogo(
                titulo = "Operador responsável",
                detalhe = atual?.let { "Atual: ${it.nome}" + if (it.eu) " (você)" else "" } ?: "Sem operador responsável",
                situacao = Situacao.OK,
            )
            if (confirmarSem && atual != null) {
                Column(Modifier.padding(18.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    Text(
                        "${atual.nome} deixa de ser o operador responsável desta máquina. Até alguém ser indicado, " +
                            "quem apontar primeiro assume.",
                        style = MaterialTheme.typography.bodyLarge,
                    )
                    if (erro != null) Aviso(erro, Situacao.ERRO)
                    BotaoPrincipal(texto = "Sim, deixar sem responsável", aoTocar = { aoIndicar(null) }, carregando = ocupado)
                    TextButton(onClick = { confirmarSem = false }, enabled = !ocupado, modifier = Modifier.align(Alignment.CenterHorizontally)) {
                        Text("Voltar")
                    }
                }
            } else {
                ListaOperadores(
                    buscar = buscar,
                    marcadoId = escolhido?.id,
                    atualId = atual?.usuarioId,
                    aoMarcar = { escolhido = it },
                    aoMudarBusca = { escolhido = null },
                    aoReceber = { lista -> lista.firstOrNull { it.eu }?.let { euMesmo = it } },
                    topo = {
                        val eu = euMesmo
                        if (eu != null && atual?.usuarioId != eu.id) {
                            BotaoPrincipal(texto = "Eu assumo", aoTocar = { aoIndicar(eu.id) }, carregando = ocupado && escolhido == null)
                        }
                    },
                )
                Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    if (erro != null) Aviso(erro, Situacao.ERRO)
                    val escolha = escolhido
                    BotaoPrincipal(
                        texto = when {
                            escolha == null -> "Escolha um operador"
                            escolha.id == atual?.usuarioId -> "${escolha.nome} já é o responsável"
                            else -> "Indicar ${escolha.nome}"
                        },
                        aoTocar = { escolha?.let { aoIndicar(it.id) } },
                        habilitado = escolha != null && escolha.id != atual?.usuarioId,
                        carregando = ocupado && escolha != null,
                    )
                    if (atual != null) {
                        OutlinedButton(
                            onClick = { confirmarSem = true },
                            enabled = !ocupado,
                            modifier = Modifier.fillMaxWidth().height(48.dp),
                            shape = MaterialTheme.shapes.medium,
                        ) { Text("Deixar sem responsável") }
                    }
                    TextButton(onClick = aoFechar, enabled = !ocupado, modifier = Modifier.align(Alignment.CenterHorizontally)) { Text("Cancelar") }
                }
            }
        }
    }
}

/** Cavidades ativas do molde (de 0 até as cavidades do Protheus). */
@Composable
fun DialogoCavidades(
    molde: MoldeApp,
    ocupado: Boolean,
    erro: String?,
    aoSalvar: (Int) -> Unit,
    aoFechar: () -> Unit,
) {
    var valor by remember(molde.id) { mutableIntStateOf(molde.cavidadesAtivas) }
    JanelaMaquina(obrigatorio = false, aoFechar = aoFechar) {
        Column {
            CabecalhoDialogo("Cavidades ativas", "Molde ${molde.codigo} · ${molde.descricao}", Situacao.OK)
            Row(
                Modifier.fillMaxWidth().padding(vertical = 24.dp),
                horizontalArrangement = Arrangement.Center,
                verticalAlignment = Alignment.CenterVertically,
            ) {
                FilledTonalButton(onClick = { if (valor > 0) valor-- }, enabled = valor > 0, modifier = Modifier.size(64.dp),
                    shape = CircleShape, contentPadding = PaddingValues(0.dp)) {
                    Text("−", fontSize = 30.sp)
                }
                Column(Modifier.width(140.dp), horizontalAlignment = Alignment.CenterHorizontally) {
                    Text("$valor", fontSize = 56.sp, fontWeight = FontWeight.Bold, color = MaterialTheme.colorScheme.primary)
                    Text("de ${molde.cavidades}", style = MaterialTheme.typography.bodyLarge, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
                FilledTonalButton(onClick = { if (valor < molde.cavidades) valor++ }, enabled = valor < molde.cavidades,
                    modifier = Modifier.size(64.dp), shape = CircleShape, contentPadding = PaddingValues(0.dp)) {
                    Text("+", fontSize = 30.sp)
                }
            }
            Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                if (erro != null) Aviso(erro, Situacao.ERRO)
                BotaoPrincipal("Salvar cavidades", { aoSalvar(valor) }, habilitado = valor != molde.cavidadesAtivas, carregando = ocupado)
                TextButton(onClick = aoFechar, modifier = Modifier.align(Alignment.CenterHorizontally)) { Text("Cancelar") }
            }
        }
    }
}

/** "25 min", "1 h 05 min". */
fun formatarMinutos(minutos: Double): String {
    val total = minutos.toLong()
    return if (total < 60) "$total min" else "${total / 60} h ${"%02d".format(total % 60)} min"
}
