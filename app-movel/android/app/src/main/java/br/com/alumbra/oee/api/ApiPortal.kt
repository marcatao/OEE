package br.com.alumbra.oee.api

import br.com.alumbra.oee.BuildConfig
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import org.json.JSONObject
import java.net.HttpURLConnection
import java.net.URL

/** Erro de uma chamada à API do portal. [semAcesso] = token recusado (401): o app volta para o login. */
class ErroApi(mensagem: String, val semAcesso: Boolean = false) : Exception(mensagem)

/** Arquivo de um envio multipart: campo do formulário (ex.: "anexos[]"), arquivo local, nome e tipo. */
data class ArquivoEnvio(val campo: String, val arquivo: java.io.File, val nome: String, val mime: String)

/** Chamadas à API do portal (/api/app/...). Sempre em JSON; o token vai em Authorization e em X-Token-App. */
object ApiPortal {
    /** 429 do portal (limite de chamadas por minuto): no lugar do "Too Many Attempts." do Laravel. */
    private const val MUITAS_TENTATIVAS = "Muitas tentativas em pouco tempo. Aguarde um minuto e tente de novo."


    private val base = BuildConfig.PORTAL_URL.trimEnd('/') + "/api/app/"

    suspend fun get(caminho: String, token: String?): JSONObject = chamar("GET", caminho, token, null)

    suspend fun delete(caminho: String, token: String?): JSONObject = chamar("DELETE", caminho, token, null)

    suspend fun post(caminho: String, token: String?, corpo: JSONObject = JSONObject()): JSONObject =
        chamar("POST", caminho, token, corpo)

    private suspend fun chamar(metodo: String, caminho: String, token: String?, corpo: JSONObject?): JSONObject =
        withContext(Dispatchers.IO) {
            val conexao = (URL(base + caminho).openConnection() as HttpURLConnection).apply {
                requestMethod = metodo
                connectTimeout = 10_000
                readTimeout = 20_000
                setRequestProperty("Accept", "application/json")
                setRequestProperty("User-Agent", "OEE-Alumbra-App/${BuildConfig.VERSION_NAME}")
                if (token != null) {
                    setRequestProperty("Authorization", "Bearer $token")
                    setRequestProperty("X-Token-App", token)
                }
                if (corpo != null) {
                    doOutput = true
                    setRequestProperty("Content-Type", "application/json; charset=utf-8")
                }
            }
            try {
                if (corpo != null) conexao.outputStream.use { it.write(corpo.toString().toByteArray()) }
                val codigo = conexao.responseCode
                val texto = (if (codigo in 200..299) conexao.inputStream else conexao.errorStream)
                    ?.bufferedReader()?.use { it.readText() }.orEmpty()
                val json = runCatching { JSONObject(texto) }.getOrElse { JSONObject() }
                if (codigo == 401) throw ErroApi(json.optString("mensagem", "Entre de novo no aplicativo."), semAcesso = true)
                if (codigo == 429) throw ErroApi(MUITAS_TENTATIVAS)
                if (codigo !in 200..299) {
                    // Laravel: "mensagem" (nossa), "message" (abort/validação) e "errors" (campos).
                    val campos = json.optJSONObject("errors")?.let { e -> e.keys().asSequence().mapNotNull { e.optJSONArray(it)?.optString(0) }.firstOrNull() }
                    val texto = json.optString("mensagem").ifEmpty { campos ?: json.optString("message") }
                    // Fora do horário de acesso (HorarioAcessoApp): só a mensagem do portal, sem o código.
                    val sufixo = if (codigo == 403 && json.optString("erro") !in listOf("fora_do_horario", "app_nao_liberado")) " (403)" else ""
                    throw ErroApi(texto.ifEmpty { "O portal respondeu com erro ($codigo)." } + sufixo)
                }
                json
            } catch (e: ErroApi) {
                throw e
            } catch (e: Exception) {
                throw ErroApi("Sem comunicação com o portal: " + br.com.alumbra.oee.rede.VerificadorRede.motivoDa(e))
            } finally {
                conexao.disconnect()
            }
        }

    /**
     * POST multipart/form-data (campos de texto + arquivos), avisando o progresso do envio (bytes enviados, total).
     * Usado na abertura da SS com fotos e vídeos. Arquivos: nome do campo (ex.: "anexos[]"), arquivo, nome e tipo.
     */
    suspend fun postMultipart(
        caminho: String,
        token: String?,
        campos: Map<String, String>,
        arquivos: List<ArquivoEnvio>,
        aoProgresso: (Long, Long) -> Unit = { _, _ -> },
    ): JSONObject = withContext(Dispatchers.IO) {
        val limite = "----OeeAlumbra" + java.util.UUID.randomUUID().toString().replace("-", "")
        val quebra = "\r\n"
        fun cabecalhoCampo(nome: String) = "--$limite${quebra}Content-Disposition: form-data; name=\"$nome\"$quebra$quebra"
        fun cabecalhoArquivo(a: ArquivoEnvio) = "--$limite${quebra}Content-Disposition: form-data; name=\"${a.campo}\"; " +
            "filename=\"${a.nome.replace("\"", "")}\"${quebra}Content-Type: ${a.mime}$quebra$quebra"
        val partesTexto = campos.map { (k, v) -> (cabecalhoCampo(k) + v + quebra).toByteArray() }
        val fim = "--$limite--$quebra".toByteArray()
        val total = partesTexto.sumOf { it.size.toLong() } + fim.size +
            arquivos.sumOf { cabecalhoArquivo(it).toByteArray().size + it.arquivo.length() + quebra.length }

        val conexao = (URL(base + caminho).openConnection() as HttpURLConnection).apply {
            requestMethod = "POST"
            connectTimeout = 15_000
            readTimeout = 120_000
            doOutput = true
            setFixedLengthStreamingMode(total)
            setRequestProperty("Accept", "application/json")
            setRequestProperty("User-Agent", "OEE-Alumbra-App/${BuildConfig.VERSION_NAME}")
            setRequestProperty("Content-Type", "multipart/form-data; boundary=$limite")
            if (token != null) {
                setRequestProperty("Authorization", "Bearer $token")
                setRequestProperty("X-Token-App", token)
            }
        }
        try {
            conexao.outputStream.use { saida ->
                var enviados = 0L
                partesTexto.forEach { saida.write(it); enviados += it.size }
                val buffer = ByteArray(64 * 1024)
                arquivos.forEach { a ->
                    val cab = cabecalhoArquivo(a).toByteArray()
                    saida.write(cab)
                    enviados += cab.size
                    a.arquivo.inputStream().use { entrada ->
                        while (true) {
                            val n = entrada.read(buffer)
                            if (n < 0) break
                            saida.write(buffer, 0, n)
                            enviados += n
                            aoProgresso(enviados, total)
                        }
                    }
                    saida.write(quebra.toByteArray())
                    enviados += quebra.length
                }
                saida.write(fim)
                aoProgresso(total, total)
            }
            lerResposta(conexao)
        } catch (e: ErroApi) {
            throw e
        } catch (e: Exception) {
            throw ErroApi("Sem comunicação com o portal: " + br.com.alumbra.oee.rede.VerificadorRede.motivoDa(e))
        } finally {
            conexao.disconnect()
        }
    }

    /** Baixa um arquivo pequeno (ex.: foto de perfil) para a memória; 404 = null. */
    suspend fun bytes(caminho: String, token: String?): ByteArray? = withContext(Dispatchers.IO) {
        val conexao = (URL(base + caminho).openConnection() as HttpURLConnection).apply {
            connectTimeout = 10_000
            readTimeout = 20_000
            setRequestProperty("User-Agent", "OEE-Alumbra-App/${BuildConfig.VERSION_NAME}")
            if (token != null) {
                setRequestProperty("Authorization", "Bearer $token")
                setRequestProperty("X-Token-App", token)
            }
        }
        try {
            if (conexao.responseCode !in 200..299) null else conexao.inputStream.use { it.readBytes() }
        } catch (e: Exception) {
            null
        } finally {
            conexao.disconnect()
        }
    }

    /** Lê a resposta JSON (erros do Laravel viram ErroApi com a mensagem do campo). */
    private fun lerResposta(conexao: HttpURLConnection): JSONObject {
        val codigo = conexao.responseCode
        val texto = (if (codigo in 200..299) conexao.inputStream else conexao.errorStream)
            ?.bufferedReader()?.use { it.readText() }.orEmpty()
        val json = runCatching { JSONObject(texto) }.getOrElse { JSONObject() }
        if (codigo == 401) throw ErroApi(json.optString("mensagem", "Entre de novo no aplicativo."), semAcesso = true)
        if (codigo == 429) throw ErroApi(MUITAS_TENTATIVAS)
        if (codigo == 413) throw ErroApi("Os anexos passaram do limite do portal. Tire alguns ou grave vídeos mais curtos.")
        if (codigo !in 200..299) {
            val campos = json.optJSONObject("errors")?.let { e -> e.keys().asSequence().mapNotNull { e.optJSONArray(it)?.optString(0) }.firstOrNull() }
            val msg = json.optString("mensagem").ifEmpty { campos ?: json.optString("message") }
            throw ErroApi(msg.ifEmpty { "O portal respondeu com erro ($codigo)." } + if (codigo == 403) " (403)" else "")
        }
        return json
    }

    /**
     * Baixa um arquivo da API (ex.: o APK da atualização) para [destino], avisando o progresso (bytes, total).
     * Devolve o valor do cabeçalho [cabecalho] da resposta (ex.: "X-Sha256"), se houver.
     */
    suspend fun baixar(
        caminho: String,
        token: String?,
        destino: java.io.File,
        cabecalho: String? = null,
        aoProgresso: (Long, Long) -> Unit = { _, _ -> },
    ): String? = withContext(Dispatchers.IO) {
        val conexao = (URL(base + caminho).openConnection() as HttpURLConnection).apply {
            connectTimeout = 10_000
            readTimeout = 60_000
            setRequestProperty("User-Agent", "OEE-Alumbra-App/${BuildConfig.VERSION_NAME}")
            if (token != null) {
                setRequestProperty("Authorization", "Bearer $token")
                setRequestProperty("X-Token-App", token)
            }
        }
        try {
            val codigo = conexao.responseCode
            if (codigo == 401) throw ErroApi("Entre de novo no aplicativo.", semAcesso = true)
            if (codigo == 429) throw ErroApi(MUITAS_TENTATIVAS)
            if (codigo !in 200..299) throw ErroApi("O portal não entregou o arquivo ($codigo).")
            val total = conexao.contentLengthLong
            destino.parentFile?.mkdirs()
            conexao.inputStream.use { entrada ->
                destino.outputStream().use { saida ->
                    val buffer = ByteArray(64 * 1024)
                    var lidos = 0L
                    while (true) {
                        val n = entrada.read(buffer)
                        if (n < 0) break
                        saida.write(buffer, 0, n)
                        lidos += n
                        aoProgresso(lidos, total)
                    }
                }
            }
            cabecalho?.let { conexao.getHeaderField(it) }
        } catch (e: ErroApi) {
            destino.delete()
            throw e
        } catch (e: Exception) {
            destino.delete()
            throw ErroApi("Download interrompido: " + br.com.alumbra.oee.rede.VerificadorRede.motivoDa(e))
        } finally {
            conexao.disconnect()
        }
    }
}
