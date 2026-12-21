package br.com.alumbra.oee.os

import br.com.alumbra.oee.api.ApiPortal
import org.json.JSONObject
import java.net.URLEncoder

/** Chamadas da função Ordens de serviço à API do portal. */
class RepositorioOs(private val token: () -> String?) {

    suspend fun resumo(): ResumoOs = resumoDe(ApiPortal.get("os/resumo", token()))

    suspend fun solicitacoes(): Pair<List<SsApp>, List<SsApp>> =
        ApiPortal.get("os/solicitacoes", token()).let { listaSsDe(it, "pendentes") to listaSsDe(it, "minhas") }

    /**
     * Mantenedor escolhido em "Apontar como" na lista "Minhas OS" (null = o próprio): a lista é dele e o "Iniciar
     * apontamento" da OS começa para ele (só quem aprova OS da área; o portal confere).
     */
    var apontarComoId: Int? = null

    /** "Minhas OS" do mantenedor escolhido, com os filtros (a mesma fila da página "Apontar horas" do portal). */
    suspend fun ordens(filtro: FiltroFila = FiltroFila()): Pair<List<OsApp>, ApontarComo?> {
        val p = mutableListOf<Pair<String, String>>()
        apontarComoId?.let { p += "mantenedor_id" to it.toString() }
        filtro.de?.let { p += "de" to it }
        filtro.ate?.let { p += "ate" to it }
        filtro.situacoes.forEach { p += "situacoes[]" to it }
        if (filtro.responsavel != "todas") p += "responsavel" to filtro.responsavel
        if (filtro.areas) p += "areas" to "1"
        val consulta = p.joinToString("&") { (k, v) -> URLEncoder.encode(k, "UTF-8") + "=" + URLEncoder.encode(v, "UTF-8") }
        val j = ApiPortal.get("os/ordens" + if (consulta.isEmpty()) "" else "?$consulta", token())
        return listaOsDe(j) to apontarComoDe(j.optJSONObject("apontar_como"))
    }

    /** 0.30.0+: "Meus chamados" (as SS e OS do usuário e as do centro de custo dele). */
    suspend fun chamados(): ChamadosOs = chamadosDe(ApiPortal.get("os/chamados", token()))

    /** 0.33.0+: detalhe da SS só para leitura (qualquer situação). */
    suspend fun detalheSs(ssId: Int): DetalheSs = detalheSsDe(ApiPortal.get("os/solicitacoes/$ssId", token()))

    suspend fun avaliacoes(): List<OsApp> = listaOsDe(ApiPortal.get("os/avaliacoes", token()))

    suspend fun detalhe(id: Int): OsApp = osDe(ApiPortal.get("os/ordens/$id", token()))

    suspend fun assumir(ssId: Int): OsApp = osDe(ApiPortal.post("os/solicitacoes/$ssId/assumir", token()).getJSONObject("ordem"))

    /** Consulta leve feita a cada toque: SS que ainda devem tocar (vazia = parar). */
    suspend fun alerta(): List<SsApp> = alertaDe(ApiPortal.get("os/alerta", token()))

    /** Recusa a SS: só ela para de tocar para este mantenedor. Devolve o que ainda deve tocar. */
    suspend fun recusar(ssId: Int): List<SsApp> = alertaDe(ApiPortal.post("os/solicitacoes/$ssId/recusar", token()))

    suspend fun rejeitar(ssId: Int, motivo: String) {
        ApiPortal.post("os/solicitacoes/$ssId/rejeitar", token(), JSONObject().put("motivo", motivo))
    }

    /** "Avaliar SS": a SS com os campos editáveis, o formulário do aprovador, as fotos/vídeos e os mantenedores. */
    suspend fun revisao(ssId: Int): RevisaoSs = revisaoDe(ApiPortal.get("os/solicitacoes/$ssId/revisao", token()))

    /**
     * Aprova a SS com a revisão dos campos (mesma regra do portal): devolve a mensagem e a OS gerada (null = a SS só foi
     * salva, ex.: passou para uma área que este mantenedor não atende).
     */
    suspend fun aprovar(ssId: Int, campos: Map<String, String>, mantenedores: List<Int>, observacao: String?): Pair<String, OsApp?> {
        val corpo = JSONObject()
        campos.forEach { (k, v) -> corpo.put(k, v) }
        corpo.put("mantenedores", org.json.JSONArray(mantenedores)).put("observacao", observacao?.takeIf { it.isNotBlank() } ?: JSONObject.NULL)
        val r = ApiPortal.post("os/solicitacoes/$ssId/aprovar", token(), corpo)
        return r.optString("mensagem") to r.optJSONObject("ordem")?.let(::osDe)
    }

    /**
     * "Só salvar as alterações" (0.32.0+): grava a revisão dos campos sem aprovar (o "Só salvar" do portal; as mudanças
     * vão para o histórico). Devolve a mensagem do portal; a SS continua pendente.
     */
    suspend fun salvarRevisao(ssId: Int, campos: Map<String, String>): String {
        val corpo = JSONObject()
        campos.forEach { (k, v) -> corpo.put(k, v) }
        return ApiPortal.post("os/solicitacoes/$ssId/salvar", token(), corpo).optString("mensagem", "Alterações salvas.")
    }

    /** Foto da SS (bytes; guardada na memória enquanto o app está aberto). */
    suspend fun imagemAnexo(anexoId: Int): ByteArray? =
        anexos[anexoId] ?: ApiPortal.bytes("os/solicitacoes/anexos/$anexoId", token())?.also { anexos[anexoId] = it }

    private val anexos = java.util.concurrent.ConcurrentHashMap<Int, ByteArray>()

    /** "Ver imagens": fotos e vídeos da OS (os da SS e os anexados depois). */
    suspend fun galeria(osId: Int): List<AnexoRemoto> =
        ApiPortal.get("os/ordens/$osId/imagens", token()).optJSONArray("anexos").lista(::anexoInteracaoDe)

    /** Foto de uma mensagem da OS (bytes; guardada na memória enquanto o app está aberto). */
    suspend fun imagemInteracao(anexoId: Int): ByteArray? =
        anexosOs[anexoId] ?: ApiPortal.bytes("os/interacoes/anexos/$anexoId", token())?.also { anexosOs[anexoId] = it }

    private val anexosOs = java.util.concurrent.ConcurrentHashMap<Int, ByteArray>()

    suspend fun baixarInteracao(anexoId: Int, destino: java.io.File) {
        if (!destino.exists() || destino.length() == 0L) ApiPortal.baixar("os/interacoes/anexos/$anexoId", token(), destino)
    }

    /** "Ver chat": mensagens e histórico da OS. */
    suspend fun conversa(osId: Int): ConversaOs = conversaDe(ApiPortal.get("os/ordens/$osId/conversa", token()))

    /** Envia mensagem (texto e/ou fotos/vídeos) na conversa da OS; devolve a conversa atualizada. */
    suspend fun enviarMensagem(osId: Int, texto: String, anexos: List<AnexoSs>, aoProgresso: (Long, Long) -> Unit = { _, _ -> }): ConversaOs =
        conversaDe(ApiPortal.postMultipart("os/ordens/$osId/conversa", token(), mapOf("texto" to texto),
            anexos.map { br.com.alumbra.oee.api.ArquivoEnvio("anexos[]", it.arquivo, it.nome, it.mime) }, aoProgresso))

    /** Vídeo da SS baixado para [destino] (para tocar no celular). */
    suspend fun baixarAnexo(anexoId: Int, destino: java.io.File) {
        if (!destino.exists() || destino.length() == 0L) ApiPortal.baixar("os/solicitacoes/anexos/$anexoId", token(), destino)
    }

    /** "Remover mantenedor" (só quem ainda não apontou horas na OS). Devolve a OS atualizada. */
    suspend fun removerMantenedor(osId: Int, mantenedorId: Int): OsApp =
        osDe(ApiPortal.post("os/ordens/$osId/mantenedores/remover", token(), JSONObject().put("mantenedor_id", mantenedorId)))

    /** `ferramentaria=1` (0.32.0+): este app pede o molde e o prazo de entrega, então recebe também a Ferramentaria. */
    suspend fun formulario(): FormularioSs = formularioDe(ApiPortal.get("os/formulario?ferramentaria=1", token()))

    /**
     * Abre a SS (multipart: campos + fotos/vídeos em "anexos[]"), avisando o progresso do envio. Devolve a mensagem do
     * portal ("Solicitação 000123 enviada…").
     */
    suspend fun abrirSs(campos: Map<String, String>, anexos: List<AnexoSs>, aoProgresso: (Long, Long) -> Unit = { _, _ -> }): String =
        ApiPortal.postMultipart(
            "os/solicitacoes", token(), campos,
            anexos.map { br.com.alumbra.oee.api.ArquivoEnvio("anexos[]", it.arquivo, it.nome, it.mime) }, aoProgresso,
        ).optString("mensagem")

    /** Solicitantes da unidade (busca por nome ou e-mail). */
    suspend fun solicitantes(unidade: String, termo: String): List<PessoaApp> =
        ApiPortal.get("os/solicitantes?unidade=${java.net.URLEncoder.encode(unidade, "UTF-8")}&q=${java.net.URLEncoder.encode(termo, "UTF-8")}", token())
            .optJSONArray("solicitantes").lista(::pessoaDe)

    /** Foto de perfil (bytes da imagem; null = sem foto). Guardada na memória enquanto o app está aberto. */
    suspend fun foto(usuarioId: Int): ByteArray? =
        fotos[usuarioId] ?: ApiPortal.bytes("os/usuarios/$usuarioId/foto", token())?.also { fotos[usuarioId] = it }

    private val fotos = java.util.concurrent.ConcurrentHashMap<Int, ByteArray>()

    /** Inicia o apontamento: do próprio mantenedor ou, com [mantenedorId], de outro ("Apontar como"). */
    suspend fun iniciar(osId: Int, mantenedorId: Int? = apontarComoId): OsApp =
        osDe(ApiPortal.post("os/ordens/$osId/iniciar", token(), JSONObject().apply { mantenedorId?.let { put("mantenedor_id", it) } }))

    /** Encerra o apontamento; devolve a OS e o aviso do portal (pediu para concluir, mas a OS ainda tem pendências). */
    suspend fun encerrar(p: EncerramentoPendente): Pair<OsApp, String?> {
        val j = ApiPortal.post(
            "os/apontamentos/${p.apontamentoId}/encerrar", token(),
            JSONObject().put("descricao", p.descricao).put("concluir_os", p.concluir)
                .put("maquina_parada", p.maquinaParada ?: JSONObject.NULL).put("fim_utc", p.fimUtc),
        )
        return osDe(j) to (if (j.has("aviso") && !j.isNull("aviso")) j.optString("aviso").takeIf { it.isNotBlank() } else null)
    }

    /** Encerra o apontamento de OUTRO mantenedor (quem aprova OS da área; o portal confere). Devolve a OS. */
    suspend fun encerrarDeOutro(apontamentoId: Int, descricao: String): OsApp =
        osDe(ApiPortal.post("os/apontamentos/$apontamentoId/encerrar", token(), JSONObject().put("descricao", descricao)))

    /** "Lançar horas manualmente" (início e fim locais "aaaa-mm-dd hh:mm"). Devolve a OS atualizada. */
    suspend fun lancarHoras(osId: Int, mantenedorId: Int, inicio: String, fim: String, descricao: String?): OsApp =
        osDe(ApiPortal.post("os/ordens/$osId/horas", token(), JSONObject().put("mantenedor_id", mantenedorId).put("inicio", inicio)
            .put("fim", fim).put("descricao", descricao ?: JSONObject.NULL)))

    /** Quadro Estoque: inclui o produto (baixa na hora) e devolve a OS atualizada. */
    suspend fun incluirEstoque(osId: Int, produtoId: Int, quantidade: Int): OsApp =
        osDe(ApiPortal.post("os/ordens/$osId/estoque", token(), JSONObject().put("produto_id", produtoId).put("quantidade", quantidade)))

    /** Quadro Estoque: remove o item da OS (volta para o estoque) e devolve a OS atualizada. */
    suspend fun removerEstoque(itemId: Int): OsApp = osDe(ApiPortal.post("os/estoque/$itemId/remover", token()))

    /** [concluidaEm] (0.33.0+, ISO com fuso): "Data/hora da conclusão" ao concluir; null = como antes. */
    suspend fun acao(osId: Int, acao: String, obs: String?, concluidaEm: String? = null): OsApp =
        osDe(ApiPortal.post("os/ordens/$osId/acao", token(), JSONObject().put("acao", acao).put("observacao", obs ?: JSONObject.NULL)
            .put("concluida_em", concluidaEm ?: JSONObject.NULL)))

    /** Grava as respostas do checklist (só os itens enviados). Devolve a OS atualizada. */
    suspend fun responderChecklist(osId: Int, itens: List<ItemChecklist>): OsApp {
        val respostas = org.json.JSONArray()
        itens.forEach {
            respostas.put(JSONObject().put("id", it.id).put("resposta", it.resposta ?: JSONObject.NULL)
                .put("observacao", it.observacao?.takeIf { o -> o.isNotBlank() } ?: JSONObject.NULL))
        }
        return osDe(ApiPortal.post("os/ordens/$osId/checklist", token(), JSONObject().put("respostas", respostas)))
    }

    /** "Adicionar mantenedor": inclui outro mantenedor da área na OS. Devolve a OS atualizada. */
    suspend fun adicionarMantenedor(osId: Int, mantenedorId: Int): OsApp =
        osDe(ApiPortal.post("os/ordens/$osId/mantenedores", token(), JSONObject().put("mantenedor_id", mantenedorId)))

    suspend fun avaliar(osId: Int, avaliacao: String, obs: String?, assinaturaPng: String, nome: String): String =
        ApiPortal.post(
            "os/ordens/$osId/avaliar", token(),
            JSONObject().put("avaliacao", avaliacao).put("observacao", obs ?: JSONObject.NULL)
                .put("assinatura", assinaturaPng).put("nome", nome),
        ).optString("mensagem")
}

/** Encerramento do apontamento guardado no celular até o portal confirmar (sem rede, o fim não se perde). */
data class EncerramentoPendente(
    val apontamentoId: Int,
    val osId: Int,
    val descricao: String,
    val concluir: Boolean,
    val maquinaParada: Boolean?,
    val fimUtc: String,
) {
    fun json(): String = JSONObject().put("ap", apontamentoId).put("os", osId).put("descricao", descricao).put("concluir", concluir)
        .put("parada", maquinaParada ?: JSONObject.NULL).put("fim", fimUtc).toString()

    companion object {
        fun de(texto: String?): EncerramentoPendente? = texto?.let {
            runCatching {
                val j = JSONObject(it)
                EncerramentoPendente(
                    j.getInt("ap"), j.getInt("os"), j.getString("descricao"), j.getBoolean("concluir"),
                    if (j.isNull("parada")) null else j.getBoolean("parada"), j.getString("fim"),
                )
            }.getOrNull()
        }
    }
}
