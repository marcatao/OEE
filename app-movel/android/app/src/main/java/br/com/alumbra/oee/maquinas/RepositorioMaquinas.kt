package br.com.alumbra.oee.maquinas

import br.com.alumbra.oee.api.ApiPortal
import org.json.JSONObject
import java.net.URLEncoder

/** Chamadas da função Máquinas à API do portal (precisam de conexão com o portal). */
class RepositorioMaquinas(private val pastaGuardada: java.io.File? = null, private val token: () -> String?) {

    suspend fun lista(): List<MaquinaResumo> = maquinasDe(ApiPortal.get("maquinas", token()))

    /** Detalhe da máquina; a resposta fica guardada no celular para abrir sem rede (último dado recebido). */
    suspend fun detalhe(id: Int): DetalheMaquina {
        val json = ApiPortal.get("maquinas/$id", token())
        guardar(id, json)
        return detalheDe(json)
    }

    /** Último detalhe recebido desta máquina (sem rede), ou null. */
    fun detalheGuardado(id: Int): DetalheMaquina? = pastaGuardada?.let { pasta ->
        runCatching { detalheDe(JSONObject(java.io.File(pasta, "maquina_$id.json").readText())) }.getOrNull()
    }

    private fun guardar(id: Int, json: JSONObject) {
        pastaGuardada?.let { pasta -> runCatching { java.io.File(pasta, "maquina_$id.json").writeText(json.toString()) } }
    }

    /**
     * [operadorId] opcional: informado = o apontamento fica com esse operador (em aberto: vira o responsável da máquina
     * até o fim do turno); null = regra automática (o campo nem vai no corpo, como antes).
     */
    suspend fun informarMotivo(apontamentoId: Int, legendaId: Int, operadorId: Int? = null): DetalheMaquina =
        detalheDe(ApiPortal.post("apontamentos/$apontamentoId/motivo", token(), JSONObject().put("legenda_id", legendaId).comOperador(operadorId)))

    /**
     * [modo]: "atual" (o apontamento em andamento inteiro passa para a OP nova) ou "novo" (encerra agora e começa outro).
     * [operadorId] opcional, como em [informarMotivo].
     */
    suspend fun trocarOp(maquinaId: Int, numero: String, modo: String, operadorId: Int? = null): DetalheMaquina =
        detalheDe(ApiPortal.post("maquinas/$maquinaId/op", token(), JSONObject().put("numero", numero).put("modo", modo).comOperador(operadorId)))

    suspend fun alterarCavidades(ferramentaId: Int, maquinaId: Int, cavidades: Int): DetalheMaquina =
        detalheDe(
            ApiPortal.post(
                "ferramentas/$ferramentaId/cavidades", token(),
                JSONObject().put("cavidades", cavidades).put("maquina_id", maquinaId),
            ),
        )

    /** Detalhes da OP (kardex, empenhos, engenharia); guardados no celular para abrir sem rede. */
    suspend fun detalhesOp(opId: Int): DetalhesOp {
        val json = ApiPortal.get("ops/$opId/detalhes", token())
        pastaGuardada?.let { pasta -> runCatching { java.io.File(pasta, "op_$opId.json").writeText(json.toString()) } }
        return detalhesOpDe(json)
    }

    fun detalhesOpGuardado(opId: Int): DetalhesOp? = pastaGuardada?.let { pasta ->
        runCatching { detalhesOpDe(JSONObject(java.io.File(pasta, "op_$opId.json").readText())) }.getOrNull()
    }

    suspend fun apontamento(id: Int): ApontamentoDetalhe = apontamentoDetalheDe(ApiPortal.get("apontamentos/$id", token()))

    /** O operador altera só a OP do apontamento (só OPs abertas); [operadorId] opcional, como em [informarMotivo]. */
    suspend fun alterarOpDoApontamento(id: Int, numero: String, operadorId: Int? = null): ApontamentoDetalhe =
        apontamentoDetalheDe(ApiPortal.post("apontamentos/$id/op", token(), JSONObject().put("numero", numero).comOperador(operadorId)))

    suspend fun perdas(opId: Int): PerdasOp = perdasOpDe(ApiPortal.get("ops/$opId/perdas", token()))

    /** Inclui uma perda: só a quantidade OU só o peso (o portal calcula o outro pelo PU) e o defeito da lista. Devolve a lista atualizada. */
    suspend fun apontarPerda(opId: Int, quantidade: Double?, peso: Double?, dia: String, maquinaId: Int, defeito: String): PerdasOp {
        val corpo = JSONObject().put("dia", dia).put("maquina_id", maquinaId).put("defeito", defeito)
        if (quantidade != null) corpo.put("quantidade", quantidade) else if (peso != null) corpo.put("peso", peso)
        return perdasOpDe(ApiPortal.post("ops/$opId/perdas", token(), corpo))
    }

    suspend fun excluirPerda(id: Int): PerdasOp = perdasOpDe(ApiPortal.delete("perdas/$id", token()))

    /** Apontar consumo: produtos do empenho da OP atual, resumo e apontamentos da máquina na OP. */
    suspend fun consumos(maquinaId: Int): PainelConsumo = painelConsumoDe(ApiPortal.get("maquinas/$maquinaId/consumos", token()))

    /** Grava um apontamento (só os produtos com alguma quantidade). Devolve o painel atualizado. */
    suspend fun apontarConsumo(maquinaId: Int, itens: Map<String, FormProdutoConsumo>, observacao: String?): PainelConsumo {
        val lista = org.json.JSONArray()
        itens.filterValues { !it.vazio }.forEach { (produto, f) -> lista.put(f.json(produto)) }
        val corpo = JSONObject().put("itens", lista)
        return painelConsumoDe(ApiPortal.post("maquinas/$maquinaId/consumos", token(), corpo))
    }

    /** Edita um apontamento (só pendente): os itens enviados substituem os gravados; o que não vier fica zerado. */
    suspend fun editarConsumo(id: Int, itens: Map<String, FormProdutoConsumo>, observacao: String?): PainelConsumo {
        val lista = org.json.JSONArray()
        itens.filterValues { !it.vazio }.forEach { (produto, f) -> lista.put(f.json(produto)) }
        val corpo = JSONObject().put("itens", lista).put("observacao", observacao?.trim()?.takeIf { it.isNotEmpty() } ?: JSONObject.NULL)
        return painelConsumoDe(ApiPortal.post("consumos/$id/editar", token(), corpo))
    }

    suspend fun excluirConsumo(id: Int): PainelConsumo = painelConsumoDe(ApiPortal.delete("consumos/$id", token()))

    /**
     * Máquina parada: encerra a parada atual e começa um 98 "sem motivo" (o operador escolhe o motivo em seguida).
     * Devolve o detalhe e o id do apontamento em que o motivo vai ser escolhido.
     */
    suspend fun dividirParada(maquinaId: Int): Pair<DetalheMaquina, Int> {
        val json = ApiPortal.post("maquinas/$maquinaId/dividir-parada", token())
        return detalheDe(json) to json.optInt("apontamento_motivo_id")
    }

    /** Usuários que podem ser o operador responsável da máquina (até 50; [busca] filtra pelo nome; o logado vem primeiro). */
    suspend fun operadores(maquinaId: Int, busca: String): List<OperadorApp> =
        operadoresDe(ApiPortal.get("maquinas/$maquinaId/operadores?q=" + URLEncoder.encode(busca, "UTF-8"), token()))

    /** Indica o operador responsável ([usuarioId] null = deixar a máquina sem responsável). Devolve o detalhe da máquina. */
    suspend fun indicarOperador(maquinaId: Int, usuarioId: Int?): DetalheMaquina =
        detalheDe(ApiPortal.post("maquinas/$maquinaId/operador", token(), JSONObject().put("usuario_id", usuarioId ?: JSONObject.NULL)))

    suspend fun buscarOps(busca: String): List<OpResumo> =
        opsDe(ApiPortal.get("ops?busca=" + URLEncoder.encode(busca, "UTF-8"), token()))
}

/** Acrescenta `operador_id` só quando escolhido: vazio = corpo idêntico ao de antes (regra automática do portal). */
internal fun JSONObject.comOperador(operadorId: Int?): JSONObject = if (operadorId != null) put("operador_id", operadorId) else this
