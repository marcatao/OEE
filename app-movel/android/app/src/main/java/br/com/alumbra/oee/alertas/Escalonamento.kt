package br.com.alumbra.oee.alertas

import br.com.alumbra.oee.api.ApiPortal
import org.json.JSONObject

/**
 * Aviso de escalonamento da Manutenção (0.31.0+; Gestor de Manutenção e Diretor Industrial): SS sem atendimento ou OS
 * sem conclusão além da meta da área. Toca até a pessoa tocar em "Ciente" ou o chamado ser atendido/concluído (a lista
 * do portal vem vazia). Regra no portal: App\Services\Manutencao\EscalonamentoManutencao.
 */
data class EscalonamentoApp(
    val id: Int,
    val nivel: String,
    val titulo: String,
    val limite: String,
    val texto: String,
) {
    val diretor: Boolean get() = nivel == "diretor"
}

class RepositorioEscalonamento(private val token: () -> String?) {

    /** Avisos em aberto sem o "Ciente" desta pessoa (vazio = parar de tocar). */
    suspend fun pendentes(): List<EscalonamentoApp> = listaDe(ApiPortal.get("escalonamentos", token()))

    /** "Ciente": o aviso para de tocar para esta pessoa (vai para o histórico da SS/OS). Devolve o que ainda toca. */
    suspend fun ciente(id: Int): List<EscalonamentoApp> = listaDe(ApiPortal.post("escalonamentos/$id/ciente", token()))

    private fun listaDe(j: JSONObject): List<EscalonamentoApp> {
        val itens = j.optJSONArray("itens") ?: return emptyList()
        return List(itens.length()) { i ->
            val o = itens.getJSONObject(i)
            EscalonamentoApp(
                id = o.optInt("id"),
                nivel = o.optString("nivel"),
                titulo = o.optString("titulo"),
                limite = o.optString("limite"),
                texto = o.optString("texto"),
            )
        }
    }
}
