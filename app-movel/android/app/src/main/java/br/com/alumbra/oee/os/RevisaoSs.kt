package br.com.alumbra.oee.os

import org.json.JSONObject

/**
 * "Avaliar SS" (GET /api/app/os/solicitacoes/{id}/revisao): a SS como o aprovador vê no detalhe do portal — os valores
 * atuais dos campos (para editar), o formulário com as listas que ELE pode escolher (as regras da abertura), as fotos e
 * vídeos da abertura e os mantenedores da área (quem aprova, se é mantenedor, entra sempre como principal).
 */
data class RevisaoSs(
    val ss: SsApp,
    val campos: CamposSs,
    val form: FormularioSs,
    val anexos: List<AnexoRemoto>,
    val mantenedores: List<MantenedorRevisao>,
    val meuMantenedorId: Int?,
    /** false = outro já aprovou ou rejeitou (a tela só mostra). */
    val pendente: Boolean,
)

/** Valores atuais da SS, nos campos do formulário. */
data class CamposSs(
    val unidade: String?,
    val areaId: Int?,
    val recursoTipo: String,
    val recursoId: Int?,
    val componenteId: Int? = null,
    /** Local da SS (0.21.0); null = sem local específico. */
    val localId: Int? = null,
    val localTexto: String? = null,
    val centroCusto: String?,
    val titulo: String,
    val tipo: String,
    val prioridade: String,
    val maquinaParada: Boolean,
    val riscoIntegridade: Boolean,
    val descricao: String,
    val solicitante: PessoaApp?,
    /** Prazo de entrega da Ferramentaria (AAAA-MM-DD; 0.32.0). */
    val prazoEntrega: String? = null,
    /** Recurso ferramenta da SH4 (SS antiga, `ferramenta_id`); false = ferramenta/molde do portal ou outro recurso. */
    val ferramentaSh4: Boolean = false,
)

/** Foto ou vídeo da abertura da SS (baixado de os/solicitacoes/anexos/{id}). */
data class AnexoRemoto(val id: Int, val nome: String, val mime: String, val video: Boolean, val tamanhoTexto: String)

/** [areas] (0.25.0+): áreas que o mantenedor atende — "Quem vai atender" acompanha a área escolhida (vazio = portal antigo). */
data class MantenedorRevisao(val id: Int, val nome: String, val eu: Boolean, val areas: List<Int> = emptyList())

fun revisaoDe(j: JSONObject): RevisaoSs {
    val s = j.getJSONObject("ss")
    val r = s.optJSONObject("recurso")
    return RevisaoSs(
        ss = ssDe(s),
        campos = CamposSs(
            unidade = s.texto("unidade"),
            areaId = s.optInt("area_executante_id").takeIf { it > 0 },
            // 0.27.0+: "chamado_para" (inclui "geral"); portal antigo: o tipo do recurso.
            recursoTipo = s.texto("chamado_para") ?: r?.optString("tipo", "maquina") ?: "maquina",
            recursoId = r?.takeIf { !it.isNull("id") }?.optInt("id"),
            componenteId = s.optInt("componente_id").takeIf { !s.isNull("componente_id") && it > 0 },
            localId = s.optInt("local_id").takeIf { !s.isNull("local_id") && it > 0 },
            localTexto = s.texto("local"),
            centroCusto = s.texto("centro_custo"),
            titulo = s.optString("titulo"),
            tipo = s.optString("tipo_valor", "corretiva"),
            prioridade = s.optString("prioridade_valor", "baixa"),
            maquinaParada = s.optBoolean("maquina_parada"),
            riscoIntegridade = s.optBoolean("risco_integridade"),
            descricao = s.optString("descricao"),
            solicitante = s.optJSONObject("solicitante_pessoa")?.let(::pessoaDe),
            prazoEntrega = s.texto("prazo_entrega"),
            // Portal antigo (sem "molde"): a ferramenta era sempre a da SH4.
            ferramentaSh4 = r?.optString("tipo") == "ferramenta" && r.has("id") && !r.isNull("id") && !r.optBoolean("molde", false),
        ),
        form = formularioDe(j.getJSONObject("formulario")),
        anexos = j.optJSONArray("anexos").lista {
            AnexoRemoto(it.optInt("id"), it.optString("nome"), it.optString("mime"), it.optBoolean("video"), it.optString("tamanho_texto"))
        },
        mantenedores = j.optJSONArray("mantenedores").lista { MantenedorRevisao(it.optInt("id"), it.optString("nome"), it.optBoolean("eu"),
            it.optJSONArray("areas")?.let { a -> List(a.length()) { i -> a.getInt(i) } }.orEmpty()) },
        meuMantenedorId = j.optInt("meu_mantenedor_id").takeIf { !j.isNull("meu_mantenedor_id") && it > 0 },
        pendente = s.optBoolean("pendente", true),
    )
}
