package br.com.alumbra.oee.maquinas

import org.json.JSONArray
import org.json.JSONObject

/*
 * Apontamento de consumo de materiais (antes o papel "Requisição de Material"):
 * GET/POST /api/app/maquinas/{id}/consumos e DELETE /api/app/consumos/{id}. Regra no portal: App\Services\ConsumoMateriais.
 */

/** Produto do empenho da OP atual da máquina (SD4, um por código, sem mão de obra). */
data class ProdutoConsumo(
    val produto: String,
    val descricao: String?,
    val um: String?,
    val empenhado: Double,
    val saldo: Double,
)

/** Resumo por produto (kg): (turno 1 + turno 2 + outros) − descarte − moído − sobra final = líquido. */
data class ResumoConsumo(
    val produto: String,
    val descricao: String?,
    val um: String?,
    val turno1: Double,
    val turno2: Double,
    /** Turno 3 e fora de turno. */
    val outros: Double,
    val consumo: Double,
    val descarte: Double,
    val moidoGerado: Double,
    val sobraFinal: Double,
    val liquido: Double,
    val apontamentos: Int,
)

data class ItemConsumo(
    val produto: String,
    val descricao: String?,
    val material: Double,
    val master: Double,
    val aditivo: Double,
    val moido: Double,
    val descarte: Double,
    val moidoGerado: Double,
    val sobraFinal: Double,
    val consumoTurno: Double,
)

data class ApontamentoConsumo(
    val id: Int,
    val apontadoEm: String?,
    /** 1, 2, 3 ou null (fora de turno). */
    val turno: Int?,
    val observacao: String?,
    val criadoPor: String?,
    val excluido: Boolean,
    val excluidoPor: String?,
    val excluidoEm: String?,
    val itens: List<ItemConsumo>,
    /** Envio ao Protheus (aprovado no portal): pendente | aprovado | enviado. */
    val statusProtheus: String = "pendente",
    val statusTexto: String = "Pendente de aprovação",
    val aprovadoPor: String? = null,
    /** Só pendente (não aprovado no portal) e não excluído pode ser editado ou excluído. */
    val editavel: Boolean = true,
    val editadoPor: String? = null,
    val editadoEm: String? = null,
)

data class PainelConsumo(
    val maquinaId: Int,
    val maquinaNome: String,
    val opId: Int?,
    val opNumero: String?,
    val opProduto: String?,
    /** Quem está logado: o responsável do apontamento. */
    val responsavel: String,
    /** Turno da máquina agora (o portal grava o do horário em que o apontamento chegar). */
    val turnoAgora: Int?,
    val produtos: List<ProdutoConsumo>,
    val resumo: List<ResumoConsumo>,
    val apontamentos: List<ApontamentoConsumo>,
)

/** Quantidades digitadas de um produto (texto, como no campo). */
data class FormProdutoConsumo(
    val material: String = "",
    val master: String = "",
    val aditivo: String = "",
    val moido: String = "",
    val descarte: String = "",
    val moidoGerado: String = "",
    val sobraFinal: String = "",
) {
    val consumoTurno: Double get() = listOf(material, master, aditivo, moido).sumOf { numeroConsumo(it) ?: 0.0 }
    val saidas: Double get() = listOf(descarte, moidoGerado, sobraFinal).sumOf { numeroConsumo(it) ?: 0.0 }
    val vazio: Boolean get() = consumoTurno <= 0 && saidas <= 0

    /** Corpo do item para a API (campos do portal). */
    fun json(produto: String): JSONObject = JSONObject().put("produto", produto).apply {
        listOf(
            "consumo_material" to material, "consumo_master" to master, "consumo_aditivo" to aditivo, "consumo_moido" to moido,
            "descarte" to descarte, "moido_gerado" to moidoGerado, "sobra_final" to sobraFinal,
        ).forEach { (campo, texto) -> numeroConsumo(texto)?.takeIf { it > 0 }?.let { put(campo, it) } }
    }
}

/** Formulário preenchido com um apontamento gravado (para editar). */
fun formDe(a: ApontamentoConsumo): Map<String, FormProdutoConsumo> {
    // Sem separador de milhar: "1.234" seria lido de volta como 1,234.
    val formato = java.text.NumberFormat.getNumberInstance(java.util.Locale("pt", "BR")).apply { isGroupingUsed = false; maximumFractionDigits = 4 }
    fun t(v: Double) = if (v > 0) formato.format(v) else ""
    return a.itens.associate { i ->
        i.produto to FormProdutoConsumo(t(i.material), t(i.master), t(i.aditivo), t(i.moido), t(i.descarte), t(i.moidoGerado), t(i.sobraFinal))
    }
}

/** Aceita "1,5", "1.5" e "1.234,5"; vazio ou inválido = null. */
fun numeroConsumo(t: String): Double? {
    val s = t.trim()
    if (s.isEmpty()) return null
    val normal = if (s.contains(',')) s.replace(".", "").replace(',', '.') else s
    return normal.toDoubleOrNull()?.takeIf { it >= 0 }
}

fun painelConsumoDe(j: JSONObject): PainelConsumo {
    fun JSONObject.t(n: String) = if (!has(n) || isNull(n)) null else optString(n).takeIf { it.isNotBlank() }
    fun JSONObject.i(n: String) = if (!has(n) || isNull(n)) null else optInt(n)
    fun <T> JSONArray?.lista(f: (JSONObject) -> T): List<T> = if (this == null) emptyList() else List(length()) { f(getJSONObject(it)) }
    val maquina = j.optJSONObject("maquina") ?: JSONObject()
    val op = j.optJSONObject("op")
    return PainelConsumo(
        maquinaId = maquina.optInt("id"),
        maquinaNome = maquina.optString("nome"),
        opId = op?.optInt("id"),
        opNumero = op?.t("numero"),
        opProduto = op?.t("produto"),
        responsavel = j.optString("responsavel"),
        turnoAgora = j.i("turno_agora"),
        produtos = j.optJSONArray("produtos").lista { p ->
            ProdutoConsumo(p.optString("produto"), p.t("descricao"), p.t("um"), p.optDouble("empenhado", 0.0), p.optDouble("saldo", 0.0))
        },
        resumo = j.optJSONArray("resumo").lista { r ->
            ResumoConsumo(
                r.optString("produto"), r.t("descricao"), r.t("um"), r.optDouble("turno_1", 0.0), r.optDouble("turno_2", 0.0),
                r.optDouble("outros", 0.0), r.optDouble("consumo", 0.0), r.optDouble("descarte", 0.0), r.optDouble("moido_gerado", 0.0),
                r.optDouble("sobra_final", 0.0), r.optDouble("liquido", 0.0), r.optInt("apontamentos"),
            )
        },
        apontamentos = j.optJSONArray("apontamentos").lista { a ->
            ApontamentoConsumo(
                a.optInt("id"), a.t("apontado_em"), a.i("turno"), a.t("observacao"), a.t("criado_por"), a.optBoolean("excluido"),
                a.t("excluido_por"), a.t("excluido_em"),
                a.optJSONArray("itens").lista { i ->
                    ItemConsumo(
                        i.optString("produto"), i.t("descricao"), i.optDouble("consumo_material", 0.0), i.optDouble("consumo_master", 0.0),
                        i.optDouble("consumo_aditivo", 0.0), i.optDouble("consumo_moido", 0.0), i.optDouble("descarte", 0.0),
                        i.optDouble("moido_gerado", 0.0), i.optDouble("sobra_final", 0.0), i.optDouble("consumo_turno", 0.0),
                    )
                },
                statusProtheus = a.optString("status_protheus", "pendente"),
                statusTexto = a.optString("status_texto", "Pendente de aprovação"),
                aprovadoPor = a.t("aprovado_por"),
                editavel = a.optBoolean("editavel", !a.optBoolean("excluido")),
                editadoPor = a.t("editado_por"),
                editadoEm = a.t("editado_em"),
            )
        },
    )
}
