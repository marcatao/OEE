package br.com.alumbra.oee.inicio

import br.com.alumbra.oee.sessao.instanteIso
import br.com.alumbra.oee.sessao.texto
import org.json.JSONArray
import org.json.JSONObject

/*
 * Tela inicial do app (0.27.0+): GET /api/app/inicio (InicioAplicativo do portal). Cada bloco vem null quando o
 * usuário não tem acesso a ele (ou quando o portal não conseguiu montar), e a tela simplesmente não mostra o painel.
 */

/** OEE (IoT) de hoje das máquinas que o usuário enxerga, em % (0 a 100). */
data class OeeInicio(
    val oee: Double?,
    val disponibilidade: Double?,
    val performance: Double?,
    val qualidade: Double?,
    val pecas: Int,
    val perdas: Double,
    val maquinas: Int,
    val produzindo: Int,
    val paradas: Int,
    val atualizadoEm: Long?,
)

data class OsRecente(
    val id: Int,
    val numero: String,
    val titulo: String,
    val situacao: String,
    val status: String,
    val alta: Boolean,
    val maquina: String?,
    val emitida: String?,
)

data class OsInicio(
    val abertas: Int,
    val emExecucao: Int,
    val aguardando: Int,
    val naFila: Int,
    val ssPendentes: Int,
    val minhas: Int?,
    val paraAvaliar: Int?,
    val recentes: List<OsRecente>,
    val podeAbrirApp: Boolean,
)

/** Postagem do Integra (resumo no início; texto inteiro no detalhe). [imagens] = ids das imagens do portal. */
data class PostagemIntegra(
    val id: Int,
    val titulo: String,
    val assunto: String?,
    val texto: String,
    val autor: String,
    val autorId: Int?,
    val autorTemFoto: Boolean,
    val quando: Long?,
    val fixada: Boolean,
    val curtidas: Int,
    val comentarios: Int,
    val imagens: List<Int>,
)

data class OpcaoLight(val id: Int, val nome: String)

data class PedidoLight(val opcaoId: Int, val nome: String, val observacao: String?)

data class CardapioInicio(
    /** Cardápio da semana publicado (a imagem vem de cardapio/imagem); null = ainda não publicado. */
    val atualId: Int?,
    val periodo: String?,
    val observacao: String?,
    val prazoAberto: Boolean,
    val ate: String,
    val pedido: PedidoLight?,
    val opcoes: List<OpcaoLight>,
)

data class Inicio(
    val oee: OeeInicio?,
    val os: OsInicio?,
    val integra: List<PostagemIntegra>?,
    val cardapio: CardapioInicio?,
    /** Quando o celular recebeu estes dados (para mostrar "atualizado há …" sem rede). */
    val recebidoEm: Long,
) {
    companion object {
        fun deJson(j: JSONObject, recebidoEm: Long = j.optLong("_recebido_em", System.currentTimeMillis())): Inicio = Inicio(
            oee = j.optJSONObject("oee")?.let { o ->
                OeeInicio(
                    oee = o.numero("oee"), disponibilidade = o.numero("disponibilidade"),
                    performance = o.numero("performance"), qualidade = o.numero("qualidade"),
                    pecas = o.optInt("pecas"), perdas = o.optDouble("perdas", 0.0),
                    maquinas = o.optInt("maquinas"), produzindo = o.optInt("produzindo"), paradas = o.optInt("paradas"),
                    atualizadoEm = o.texto("atualizado_em")?.let(::instanteIso),
                )
            },
            os = j.optJSONObject("os")?.let { o ->
                OsInicio(
                    abertas = o.optInt("abertas"), emExecucao = o.optInt("em_execucao"), aguardando = o.optInt("aguardando"),
                    naFila = o.optInt("na_fila"), ssPendentes = o.optInt("ss_pendentes"),
                    minhas = if (o.isNull("minhas")) null else o.optInt("minhas"),
                    paraAvaliar = if (o.isNull("para_avaliar")) null else o.optInt("para_avaliar"),
                    recentes = (o.optJSONArray("recentes") ?: JSONArray()).objetos().map { r ->
                        OsRecente(
                            id = r.optInt("id"), numero = r.optString("numero"), titulo = r.optString("titulo"),
                            situacao = r.optString("situacao"), status = r.optString("status"), alta = r.optBoolean("alta"),
                            maquina = r.texto("maquina"), emitida = r.texto("emitida"),
                        )
                    },
                    podeAbrirApp = o.optBoolean("pode_abrir_app"),
                )
            },
            integra = j.optJSONObject("integra")?.let { i -> (i.optJSONArray("postagens") ?: JSONArray()).objetos().map(::postagem) },
            cardapio = j.optJSONObject("cardapio")?.let(::cardapio),
            recebidoEm = recebidoEm,
        )

        fun postagem(p: JSONObject) = PostagemIntegra(
            id = p.optInt("id"), titulo = p.optString("titulo"), assunto = p.texto("assunto"), texto = p.optString("texto"),
            autor = p.optString("autor"), autorId = if (p.isNull("autor_id")) null else p.optInt("autor_id"),
            autorTemFoto = p.optBoolean("autor_tem_foto"), quando = p.texto("quando")?.let(::instanteIso),
            fixada = p.optBoolean("fixada"), curtidas = p.optInt("curtidas"), comentarios = p.optInt("comentarios"),
            imagens = (p.optJSONArray("imagens") ?: JSONArray()).let { a -> List(a.length()) { a.optInt(it) } },
        )

        fun cardapio(c: JSONObject): CardapioInicio {
            val atual = c.optJSONObject("atual")
            val light = c.optJSONObject("light") ?: JSONObject()
            return CardapioInicio(
                atualId = atual?.optInt("id"), periodo = atual?.texto("periodo"), observacao = atual?.texto("observacao"),
                prazoAberto = light.optBoolean("prazo_aberto"), ate = light.optString("ate", "08:30"),
                pedido = light.optJSONObject("pedido")?.let { PedidoLight(it.optInt("opcao_id"), it.optString("nome"), it.texto("observacao")) },
                opcoes = (light.optJSONArray("opcoes") ?: JSONArray()).objetos().map { OpcaoLight(it.optInt("id"), it.optString("nome")) },
            )
        }
    }
}

private fun JSONObject.numero(chave: String): Double? = if (isNull(chave) || !has(chave)) null else optDouble(chave).takeIf { !it.isNaN() }

private fun JSONArray.objetos(): List<JSONObject> = List(length()) { getJSONObject(it) }
