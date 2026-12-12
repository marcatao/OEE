package br.com.alumbra.oee.inicio

import android.util.LruCache
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.asImageBitmap
import br.com.alumbra.oee.api.ApiPortal
import br.com.alumbra.oee.api.ArquivoEnvio
import br.com.alumbra.oee.os.reduzida
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import org.json.JSONObject
import java.io.File

/**
 * Imagens das telas (foto de perfil, imagens do Integra, cardápio). [emMemoria] responde na hora (sem piscar ao voltar
 * para a tela); [carregar] baixa do portal. As chaves são o caminho na API (ex.: "integra/imagens/12").
 */
interface FonteImagens {
    fun emMemoria(chave: String): ImageBitmap?
    suspend fun carregar(chave: String): ImageBitmap?
}

/** Resultado da troca da foto: o portal sempre grava; [entra] diz se o Microsoft Entra ID também foi atualizado. */
data class ResultadoFoto(val entra: Boolean, val mensagem: String)

/** Chamadas da tela inicial e do perfil (/api/app/inicio, integra, cardapio, perfil). */
class RepositorioInicio(private val pastaTemporaria: File, private val token: () -> String?) : FonteImagens {

    private val imagens = object : LruCache<String, ImageBitmap>(24 * 1024 * 1024) {
        override fun sizeOf(key: String, value: ImageBitmap) = value.width * value.height * 4
    }

    /** Início com os painéis; devolve também o JSON (com a hora do recebimento) para guardar no celular. */
    suspend fun inicio(): Pair<Inicio, String> {
        val agora = System.currentTimeMillis()
        val json = ApiPortal.get("inicio", token()).put("_recebido_em", agora)
        return Inicio.deJson(json, agora) to json.toString()
    }

    suspend fun postagem(id: Int): PostagemIntegra = Inicio.postagem(ApiPortal.get("integra/$id", token()).getJSONObject("postagem"))

    suspend fun pedirLight(opcaoId: Int, observacao: String?): CardapioInicio = Inicio.cardapio(
        ApiPortal.post("cardapio/light", token(), JSONObject().put("opcao_id", opcaoId).put("observacao", observacao ?: JSONObject.NULL))
            .getJSONObject("cardapio"),
    )

    suspend fun cancelarLight(): CardapioInicio = Inicio.cardapio(ApiPortal.post("cardapio/light/cancelar", token()).getJSONObject("cardapio"))

    /** /api/app/eu: confirma a sessão (e o horário de acesso) e traz os dados do perfil atualizados. */
    suspend fun eu(): JSONObject = ApiPortal.get("eu", token())

    suspend fun salvarPerfil(setor: String, cargo: String, celular: String, emailContato: String): String {
        val corpo = JSONObject()
            .put("setor", setor.trim().ifEmpty { JSONObject.NULL })
            .put("cargo", cargo.trim().ifEmpty { JSONObject.NULL })
            .put("celular", celular.trim().ifEmpty { JSONObject.NULL })
            .put("email_contato", emailContato.trim().ifEmpty { JSONObject.NULL })
        return ApiPortal.post("perfil", token(), corpo).optString("mensagem", "Perfil atualizado.")
    }

    /** Envia a foto já recortada (JPEG quadrado). O portal grava e manda ao Entra ID. */
    suspend fun salvarFoto(jpeg: ByteArray, usuarioId: Int): ResultadoFoto {
        val arquivo = withContext(Dispatchers.IO) {
            File(pastaTemporaria.apply { mkdirs() }, "foto-perfil.jpg").apply { writeBytes(jpeg) }
        }
        try {
            val r = ApiPortal.postMultipart("perfil/foto", token(), emptyMap(), listOf(ArquivoEnvio("foto", arquivo, "foto.jpg", "image/jpeg")))
            // A foto antiga sai da memória: a próxima leitura baixa a nova.
            imagens.snapshot().keys.filter { it.startsWith("usuarios/$usuarioId/foto") }.forEach { imagens.remove(it) }
            return ResultadoFoto(r.optBoolean("entra"), r.optString("mensagem", "Foto atualizada."))
        } finally {
            arquivo.delete()
        }
    }

    override fun emMemoria(chave: String): ImageBitmap? = imagens.get(chave)

    override suspend fun carregar(chave: String): ImageBitmap? {
        imagens.get(chave)?.let { return it }
        val bytes = ApiPortal.bytes(chave, token()) ?: return null
        val bitmap = withContext(Dispatchers.Default) { runCatching { reduzida(bytes, 1280)?.asImageBitmap() }.getOrNull() } ?: return null
        imagens.put(chave, bitmap)
        return bitmap
    }

    companion object {
        fun chaveFoto(usuarioId: Int, versao: String?) = "usuarios/$usuarioId/foto?v=${versao ?: "0"}"
        fun chaveImagemIntegra(id: Int) = "integra/imagens/$id"
        fun chaveCardapio(id: Int) = "cardapio/imagem?c=$id"
    }
}
