package br.com.alumbra.oee.maquinas

import org.json.JSONObject

/** Apontamento de perdas da OP (GET/POST /api/app/ops/{id}/perdas, DELETE /api/app/perdas/{id}). */
data class PerdaApp(
    val id: Int,
    val dia: String,
    val quantidade: Double,
    val peso: Double?,
    val pesoUnitario: Double?,
    val texto: String,
    val maquina: String?,
    val observacao: String?,
    val origem: String,
    val criadoPor: String?,
    val criadoEm: String?,
    val excluida: Boolean,
    val excluidoPor: String?,
    val excluidoEm: String?,
    /** Turno da máquina no horário do lançamento: 1, 2, 3 ou null (fora de turno / portal antigo). */
    val turno: Int? = null,
    /** Defeito da lista fixa (código e nome); null nas perdas antigas, que têm só a observação. */
    val defeito: String? = null,
    val defeitoNome: String? = null,
    /** O portal mandou o campo "turno" (para não mostrar "fora de turno" com portal antigo). */
    val temTurno: Boolean = false,
)

data class PerdasOp(
    val opId: Int,
    val numero: String,
    val produto: String,
    val quantidadeOp: Double,
    /** PU = peso de 1 peça em kg (B1_PESO); null = sem PU (só a quantidade pode ser apontada). */
    val pesoUnitario: Double?,
    val totalQuantidade: Double,
    val totalPeso: Double,
    val apontamentos: Int,
    val perdas: List<PerdaApp>,
    /** Lista fixa dos defeitos (código, nome), vinda do portal; vazia = usa DEFEITOS_PERDA. */
    val defeitos: List<Pair<String, String>> = DEFEITOS_PERDA,
)

fun perdasOpDe(j: JSONObject): PerdasOp {
    val op = j.optJSONObject("op") ?: JSONObject()
    fun JSONObject.t(n: String) = if (!has(n) || isNull(n)) null else optString(n).takeIf { it.isNotBlank() }
    fun JSONObject.d(n: String) = if (!has(n) || isNull(n)) null else optDouble(n)
    val lista = j.optJSONArray("perdas")
    return PerdasOp(
        opId = op.optInt("id"),
        numero = op.optString("numero"),
        produto = op.optString("produto"),
        quantidadeOp = op.optDouble("quantidade", 0.0),
        pesoUnitario = j.d("peso_unitario")?.takeIf { it > 0 },
        totalQuantidade = j.optDouble("total_quantidade", 0.0),
        totalPeso = j.optDouble("total_peso", 0.0),
        apontamentos = j.optInt("apontamentos"),
        defeitos = j.optJSONArray("defeitos")?.let { a -> List(a.length()) { a.getJSONObject(it).let { d -> d.optString("codigo") to d.optString("nome") } } }
            ?.filter { it.first.isNotBlank() }?.takeIf { it.isNotEmpty() } ?: DEFEITOS_PERDA,
        perdas = if (lista == null) emptyList() else List(lista.length()) { i ->
            val p = lista.getJSONObject(i)
            PerdaApp(
                p.optInt("id"), p.optString("dia"), p.optDouble("quantidade", 0.0), p.d("peso"), p.d("peso_unitario"),
                p.optString("texto"), p.t("maquina"), p.t("observacao"), p.optString("origem"), p.t("criado_por"),
                p.t("criado_em"), p.optBoolean("excluida"), p.t("excluido_por"), p.t("excluido_em"),
                turno = if (!p.has("turno") || p.isNull("turno")) null else p.optInt("turno"),
                temTurno = p.has("turno"),
                defeito = p.t("defeito"),
                defeitoNome = p.t("defeito_nome"),
            )
        },
    )
}

/** Os mesmos defeitos de PerdaOp::DEFEITOS no portal (usados só se o portal não mandar a lista). */
val DEFEITOS_PERDA: List<Pair<String, String>> = listOf(
    "falha" to "Falha", "cor" to "Cor", "rebarba" to "Rebarba", "pinta" to "Pinta", "mancha" to "Mancha",
    "umidade" to "Umidade", "quebrada" to "Quebrada", "rechupe" to "Rechupe", "empenamento" to "Empenamento",
    "marca_extrator" to "Marca de extrator", "sujeira" to "Sujeira", "riscos" to "Riscos", "queimada" to "Queimada",
    "marca_trinca" to "Marca de trinca", "marca_agua" to "Marca d'água", "dispersao_material" to "Dispersão do material",
)
