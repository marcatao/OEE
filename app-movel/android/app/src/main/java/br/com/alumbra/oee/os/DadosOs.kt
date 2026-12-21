package br.com.alumbra.oee.os

import org.json.JSONArray
import org.json.JSONObject
import java.time.OffsetDateTime

/** Dados da função Ordens de serviço, como a API do portal (/api/app/os/...) devolve. */

data class SsApp(
    val id: Int,
    val numero: String,
    val titulo: String,
    val descricao: String,
    val statusRotulo: String,
    val prioridade: String,
    val tipo: String,
    val maquina: String?,
    val maquinaParada: Boolean,
    val area: String?,
    val solicitante: String?,
    val abertaEm: String?,
    val os: String?,
    val motivoRejeicao: String?,
    /** Este mantenedor recusou a SS no app (não toca mais para ele; ainda pode assumir). */
    val recusada: Boolean = false,
)

data class ApontamentoOs(
    val id: Int,
    val osId: Int,
    val mantenedor: String?,
    val inicioUtc: String?,
    val inicio: String?,
    val fim: String?,
    val minutos: Int,
    val descricao: String?,
    // 0.25.0+: para a lista completa (normal, extra, lançado por) e para encerrar o de outro mantenedor.
    val mantenedorId: Int? = null,
    val minutosNormais: Int? = null,
    val minutosExtras: Int? = null,
    val lancadoPor: String? = null,
)

/** Item do checklist da preventiva (resposta: ok | nok | na | null = sem resposta). */
data class ItemChecklist(
    val id: Int,
    val descricao: String,
    val resposta: String?,
    val observacao: String?,
    val respondidoPor: String? = null,
    val respondidoEm: String? = null,
)

/**
 * Mantenedor da OS (principal = responsável) ou que pode ser incluído nela. [podeRemover] = ainda não apontou horas na
 * OS (só esses saem); [apontando] = está com o cronômetro rodando nela.
 */
data class MantenedorOs(
    val id: Int,
    val nome: String,
    val principal: Boolean = false,
    val podeRemover: Boolean = false,
    val apontando: Boolean = false,
    /** 0.33.0+: por que não pode sair da OS (apontando agora / já tem apontamento). */
    val motivoNaoRemover: String? = null,
    /** 0.33.0+: áreas do mantenedor (busca por nome ou área no "Adicionar mantenedor"). */
    val areas: String? = null,
)

data class OsApp(
    val id: Int,
    val numero: String,
    val titulo: String,
    val status: String,
    val statusRotulo: String,
    val prioridade: String,
    val maquina: String?,
    val maquinaParada: Boolean,
    val area: String?,
    val centroCusto: String?,
    val setor: String?,
    val solicitante: String?,
    val responsavel: String?,
    // Só no detalhe:
    val descricao: String? = null,
    val solucao: String? = null,
    val tipo: String? = null,
    val abertura: String? = null,
    val concluidaEm: String? = null,
    val totalMinutos: Int = 0,
    val podeExecutar: Boolean = false,
    val podeAvaliar: Boolean = false,
    val acoes: List<Pair<String, String>> = emptyList(),
    val meuApontamento: ApontamentoOs? = null,
    val apontamentos: List<ApontamentoOs> = emptyList(),
    val checklist: List<ItemChecklist> = emptyList(),
    val respostasChecklist: List<Opcao> = emptyList(),
    val podeResponderChecklist: Boolean = false,
    /** Preventiva (PAMP) de onde a OS veio: "COD — descrição". */
    val plano: String? = null,
    /** OS preventiva sem checklist: o motivo (sem plano, ou plano sem itens). */
    val checklistAviso: String? = null,
    val mantenedores: List<MantenedorOs> = emptyList(),
    val mantenedoresDisponiveis: List<MantenedorOs> = emptyList(),
    /** 0.33.0+: "Data/hora da conclusão" não pode ser antes disto (abertura da OS ou fim do último apontamento), ISO. */
    val conclusaoMinimo: String? = null,
    /** O que ainda impede concluir (apontamento aberto de outro, mantenedor sem apontamento); vazio = pode. */
    val impedimentosConcluir: List<String> = emptyList(),
    // Só na lista "Minhas OS" (0.22.0+): data de emissão e os nomes dos mantenedores da OS.
    val emitidaEm: String? = null,
    val nomesMantenedores: List<String> = emptyList(),
    // Só no detalhe (0.25.0+): "Apontar como" (o próprio primeiro), lançar horas à mão e o quadro Estoque.
    val apontarComo: List<ComoNaOs> = emptyList(),
    val podeLancarHoras: Boolean = false,
    val estoque: EstoqueOs? = null,
    /** Fotos e vídeos da OS ("Ver imagens (N)"; 0.25.0+). */
    val imagens: Int = 0,
)

/** "Ver chat" da OS: mensagens e histórico em ordem (a mesma conversa do portal). */
data class ConversaOs(val podeEscrever: Boolean, val maxAnexos: Int, val maxBytes: Long, val itens: List<ItemConversa>)

/** [tipo] = "mensagem" (texto e anexos) ou "evento" (histórico: [acao], [status] e observação em [texto]). */
data class ItemConversa(
    val id: Int, val tipo: String, val autor: String, val minha: Boolean, val quando: String?, val texto: String?,
    val acao: String? = null, val status: String? = null, val anexos: List<AnexoRemoto> = emptyList(),
)

/** Anexo de mensagem da OS (baixado por os/interacoes/anexos/{id}). */
fun anexoInteracaoDe(j: JSONObject) = AnexoRemoto(j.optInt("id"), j.optString("nome"), j.optString("mime"), j.optBoolean("video"),
    j.optString("tamanho_texto"))

fun conversaDe(j: JSONObject) = ConversaOs(
    j.optBoolean("pode_escrever"), j.optInt("max_anexos", 5), j.optLong("max_bytes", 20L * 1024 * 1024),
    j.optJSONArray("itens").lista {
        ItemConversa(it.optInt("id"), it.optString("tipo"), it.optString("autor"), it.optBoolean("minha"), it.texto("quando"), it.texto("texto"),
            it.texto("acao"), it.texto("status"), it.optJSONArray("anexos").lista(::anexoInteracaoDe))
    },
)

/** Opção do "Apontar como" da OS: o próprio ([eu]) ou outro mantenedor da área. */
data class ComoNaOs(val id: Int, val nome: String, val eu: Boolean)

/** Quadro "Estoque" da OS: itens usados e, para quem executa a OS aberta, os produtos que dá para incluir. */
data class EstoqueOs(val pode: Boolean, val total: Double, val itens: List<ItemEstoqueOs>, val produtos: List<ProdutoEstoqueOs>)

data class ItemEstoqueOs(val id: Int, val produto: String, val marca: String?, val quantidade: Int, val valorTotal: Double?, val lancadoPor: String?, val data: String?)

data class ProdutoEstoqueOs(val id: Int, val descricao: String, val marca: String?, val disponivel: Int, val valorUnitario: Double?)

/**
 * "Apontar como" da lista "Minhas OS" (a mesma regra da página "Apontar horas" do portal): o mantenedor escolhido, com
 * a jornada e as horas de hoje, as opções (o próprio e, para quem aprova OS, os das mesmas áreas) e as opções dos filtros.
 */
data class ApontarComo(
    val escolhidoId: Int?,
    val escolhidoNome: String?,
    val eu: Boolean,
    val jornada: String?,
    val hojeMinutos: Int,
    val opcoes: List<Opcao>,
    val situacoes: List<Opcao>,
    val responsavel: List<Opcao>,
    /** 0.33.0+: áreas executantes do escolhido (check "Todas as OS das minhas áreas executantes"). */
    val areas: List<String> = emptyList(),
)

/** Filtros da lista "Minhas OS" (vazios = a lista de sempre). Datas em "aaaa-mm-dd". */
data class FiltroFila(
    val de: String? = null,
    val ate: String? = null,
    val situacoes: Set<String> = emptySet(),
    val responsavel: String = "todas",
    /** 0.33.0+: "Todas as OS das minhas áreas executantes" (todas as OS das áreas do mantenedor escolhido). */
    val areas: Boolean = false,
) {
    val ativo: Boolean get() = de != null || ate != null || situacoes.isNotEmpty() || responsavel != "todas"
}

fun apontarComoDe(j: JSONObject?): ApontarComo? = j?.let {
    val e = it.optJSONObject("escolhido")
    ApontarComo(
        escolhidoId = e?.optInt("id"), escolhidoNome = e?.texto("nome"), eu = e?.optBoolean("eu") ?: true,
        jornada = e?.texto("jornada"), hojeMinutos = e?.optInt("hoje_minutos") ?: 0,
        opcoes = it.optJSONArray("opcoes").lista { o -> Opcao(o.optInt("id").toString(), o.optString("nome")) },
        situacoes = it.optJSONArray("situacoes").lista { o -> Opcao(o.optString("valor"), o.optString("rotulo")) },
        responsavel = it.optJSONArray("responsavel").lista { o -> Opcao(o.optString("valor"), o.optString("rotulo")) },
        areas = e?.optJSONArray("areas")?.let { a -> List(a.length()) { i -> a.getString(i) } }.orEmpty(),
    )
}

/** 0.33.0+: detalhe da SS só para leitura ("Minhas solicitações" e "Meus chamados"). */
data class DetalheSs(
    val ss: SsApp,
    val unidade: String?,
    val centroCusto: String?,
    val local: String?,
    val anexos: List<AnexoRemoto>,
    val historico: List<Pair<String?, String>>,
    val osId: Int?,
    val osNumero: String?,
    val osStatus: String?,
    val osConcluidaEm: String?,
    val osMantenedores: List<String>,
)

fun detalheSsDe(j: JSONObject): DetalheSs {
    val o = j.optJSONObject("ordem")
    return DetalheSs(
        ss = ssDe(j),
        unidade = j.texto("unidade"), centroCusto = j.texto("centro_custo"), local = j.texto("local"),
        anexos = j.optJSONArray("anexos").lista(::anexoInteracaoDe),
        historico = j.optJSONArray("historico").lista { it.texto("quando") to it.optString("texto") },
        osId = o?.takeIf { !it.isNull("id") }?.optInt("id"), osNumero = o?.texto("numero"), osStatus = o?.texto("status_rotulo"),
        osConcluidaEm = o?.texto("concluida_em"),
        osMantenedores = o?.optJSONArray("mantenedores")?.let { a -> List(a.length()) { i -> a.getString(i) } }.orEmpty(),
    )
}

data class ResumoOs(
    val servidorAgoraMs: Long?,
    val mantenedor: String?,
    val podeAprovar: Boolean,
    val podeExecutar: Boolean,
    val podeSolicitar: Boolean,
    val pendentes: List<SsApp>,
    val minhasAbertas: Int,
    val avaliacoes: Int,
    val rodando: ApontamentoOs?,
    val rodandoOs: OsApp?,
    /** 0.30.0+: as SS que TOCAM (cadastro de mantenedor ativo da unidade); portal antigo = [pendentes]. */
    val alerta: List<SsApp> = pendentes,
    /** 0.30.0+: só solicitante (lista "Meus chamados" no lugar das abas do mantenedor). */
    val soSolicitante: Boolean = false,
)

/** 0.30.0+: "Meus chamados" — SS e OS que o usuário vê (as dele e as do centro de custo dele). */
data class ChamadosOs(val ss: List<SsApp>, val os: List<OsApp>, val minhasSs: Set<Int>, val minhasOs: Set<Int>)

data class Opcao(val valor: String, val rotulo: String)

internal fun JSONObject.texto(nome: String): String? = if (isNull(nome) || !has(nome)) null else optString(nome)

internal inline fun <T> JSONArray?.lista(conv: (JSONObject) -> T): List<T> =
    if (this == null) emptyList() else List(length()) { conv(getJSONObject(it)) }

fun paraMs(iso: String?): Long? = iso?.let { runCatching { OffsetDateTime.parse(it).toInstant().toEpochMilli() }.getOrNull() }

fun ssDe(j: JSONObject) = SsApp(
    j.optInt("id"), j.optString("numero"), j.optString("titulo"), j.optString("descricao"), j.optString("status_rotulo"),
    j.optString("prioridade_rotulo"), j.optString("tipo"), j.texto("maquina"), j.optBoolean("maquina_parada"), j.texto("area"),
    j.texto("solicitante"), j.texto("aberta_em"), j.texto("os"), j.texto("motivo_rejeicao"), j.optBoolean("recusada"),
)

/** /os/alerta: só as SS que ainda devem tocar para o usuário. */
fun alertaDe(j: JSONObject) = j.optJSONArray("pendentes").lista {
    SsApp(it.optInt("id"), "", it.optString("titulo"), "", "", "", "", it.texto("maquina"), it.optBoolean("maquina_parada"),
        null, null, null, null, null)
}

fun apontamentoOsDe(j: JSONObject?) = j?.let {
    ApontamentoOs(
        it.optInt("id"), it.optInt("ordem_servico_id"), it.texto("mantenedor"), it.texto("inicio_utc"), it.texto("inicio"),
        it.texto("fim"), it.optInt("minutos"), it.texto("descricao"),
        mantenedorId = it.optInt("mantenedor_id").takeIf { id -> id > 0 },
        minutosNormais = if (it.isNull("minutos_normais") || !it.has("minutos_normais")) null else it.optInt("minutos_normais"),
        minutosExtras = if (it.isNull("minutos_extras") || !it.has("minutos_extras")) null else it.optInt("minutos_extras"),
        lancadoPor = it.texto("lancado_por"),
    )
}

fun osDe(j: JSONObject) = OsApp(
    id = j.optInt("id"), numero = j.optString("numero"), titulo = j.optString("titulo"), status = j.optString("status"),
    statusRotulo = j.optString("status_rotulo"), prioridade = j.optString("prioridade_rotulo"), maquina = j.texto("maquina"),
    maquinaParada = j.optBoolean("maquina_parada"), area = j.texto("area"), centroCusto = j.texto("centro_custo"),
    setor = j.texto("setor"), solicitante = j.texto("solicitante"), responsavel = j.texto("responsavel"),
    descricao = j.texto("descricao"), solucao = j.texto("solucao"), tipo = j.texto("tipo"), abertura = j.texto("abertura"),
    concluidaEm = j.texto("concluida_em"), totalMinutos = j.optInt("total_minutos"), podeExecutar = j.optBoolean("pode_executar"),
    podeAvaliar = j.optBoolean("pode_avaliar"),
    acoes = j.optJSONArray("acoes").lista { it.optString("acao") to it.optString("rotulo") },
    meuApontamento = apontamentoOsDe(j.optJSONObject("meu_apontamento")),
    apontamentos = j.optJSONArray("apontamentos").lista { apontamentoOsDe(it)!! },
    checklist = j.optJSONArray("checklist").lista {
        ItemChecklist(it.optInt("id"), it.optString("descricao"), it.texto("resposta"), it.texto("observacao"),
            it.texto("respondido_por"), it.texto("respondido_em"))
    },
    respostasChecklist = j.optJSONArray("respostas_checklist").lista { Opcao(it.optString("valor"), it.optString("rotulo")) },
    podeResponderChecklist = j.optBoolean("pode_responder_checklist"),
    plano = j.texto("plano"),
    checklistAviso = j.texto("checklist_aviso"),
    mantenedores = j.optJSONArray("mantenedores").lista {
        MantenedorOs(it.optInt("id"), it.optString("nome"), it.optBoolean("principal"), it.optBoolean("pode_remover"), it.optBoolean("apontando"),
            motivoNaoRemover = it.texto("motivo_nao_remover"))
    },
    mantenedoresDisponiveis = j.optJSONArray("mantenedores_disponiveis").lista {
        MantenedorOs(it.optInt("id"), it.optString("nome"), areas = it.texto("areas")?.takeIf { a -> a.isNotBlank() })
    },
    conclusaoMinimo = j.texto("conclusao_minimo"),
    impedimentosConcluir = j.optJSONArray("impedimentos_concluir")?.let { a -> List(a.length()) { a.getString(it) } }.orEmpty(),
    emitidaEm = j.texto("emitida_em"),
    imagens = j.optInt("imagens"),
    nomesMantenedores = j.optJSONArray("mantenedores_nomes")?.let { a -> List(a.length()) { a.getString(it) } }.orEmpty(),
    apontarComo = j.optJSONArray("apontar_como").lista { ComoNaOs(it.optInt("id"), it.optString("nome"), it.optBoolean("eu")) },
    podeLancarHoras = j.optBoolean("pode_lancar_horas"),
    estoque = j.optJSONObject("estoque")?.let { e ->
        EstoqueOs(
            e.optBoolean("pode"), e.optDouble("total", 0.0),
            e.optJSONArray("itens").lista {
                ItemEstoqueOs(it.optInt("id"), it.optString("produto"), it.texto("marca"), it.optInt("quantidade"),
                    if (it.isNull("valor_total")) null else it.optDouble("valor_total"), it.texto("lancado_por"), it.texto("data"))
            },
            e.optJSONArray("produtos").lista {
                ProdutoEstoqueOs(it.optInt("id"), it.optString("descricao"), it.texto("marca"), it.optInt("disponivel"),
                    if (it.isNull("valor_unitario")) null else it.optDouble("valor_unitario"))
            },
        )
    },
)

fun resumoDe(j: JSONObject) = ResumoOs(
    servidorAgoraMs = paraMs(j.texto("servidor_agora")),
    mantenedor = j.optJSONObject("mantenedor")?.optString("nome"),
    podeAprovar = j.optBoolean("pode_aprovar"),
    podeExecutar = j.optBoolean("pode_executar"),
    podeSolicitar = j.optBoolean("pode_solicitar"),
    pendentes = j.optJSONArray("pendentes").lista(::ssDe),
    minhasAbertas = j.optInt("minhas_abertas"),
    avaliacoes = j.optInt("avaliacoes"),
    rodando = apontamentoOsDe(j.optJSONObject("rodando")),
    rodandoOs = j.optJSONObject("rodando")?.optJSONObject("os")?.let(::osDe),
    alerta = if (j.has("alerta")) j.optJSONArray("alerta").lista(::ssDe) else j.optJSONArray("pendentes").lista(::ssDe),
    soSolicitante = j.optBoolean("so_solicitante"),
)

fun chamadosDe(j: JSONObject): ChamadosOs {
    val ss = j.optJSONArray("ss")
    val os = j.optJSONArray("os")
    return ChamadosOs(
        ss = ss.lista(::ssDe),
        os = os.lista(::osDe),
        minhasSs = ss.lista { it }.filter { it.optBoolean("minha") }.map { it.optInt("id") }.toSet(),
        minhasOs = os.lista { it }.filter { it.optBoolean("minha") }.map { it.optInt("id") }.toSet(),
    )
}

fun listaSsDe(j: JSONObject, chave: String) = j.optJSONArray(chave).lista(::ssDe)

fun listaOsDe(j: JSONObject) = j.optJSONArray("ordens").lista(::osDe)
