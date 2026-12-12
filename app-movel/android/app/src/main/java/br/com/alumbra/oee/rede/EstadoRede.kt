package br.com.alumbra.oee.rede

import android.content.Context
import android.net.ConnectivityManager
import android.net.NetworkCapabilities
import br.com.alumbra.oee.BuildConfig
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import java.net.HttpURLConnection
import java.net.URL

/**
 * Situação da conexão (0.28.0+: o app funciona em qualquer rede — Wi-Fi da fábrica, outra Wi-Fi ou dados móveis; quem
 * pode usar o app é decidido no portal, pela marca "Permite mobile" do cadastro do usuário).
 */
data class EstadoRede(
    /** "Wi-Fi", "Dados móveis", "Rede cabeada" ou null sem conexão. */
    val tipo: String?,
    val portalAcessivel: Boolean?,
    /** Motivo da falha ao falar com o portal (certificado, tempo esgotado, endereço...), para diagnóstico. */
    val motivoPortal: String? = null,
) {
    val conectado: Boolean get() = tipo != null

    /** Com internet e o portal respondendo (ou ainda sem a conferência do portal). */
    val online: Boolean get() = conectado && portalAcessivel != false
}

object VerificadorRede {

    fun estadoAtual(contexto: Context): EstadoRede {
        val conectividade = contexto.getSystemService(ConnectivityManager::class.java)
        val capacidades = conectividade.getNetworkCapabilities(conectividade.activeNetwork)
        val tipo = when {
            capacidades == null || !capacidades.hasCapability(NetworkCapabilities.NET_CAPABILITY_INTERNET) -> null
            capacidades.hasTransport(NetworkCapabilities.TRANSPORT_WIFI) -> "Wi-Fi"
            capacidades.hasTransport(NetworkCapabilities.TRANSPORT_CELLULAR) -> "Dados móveis"
            capacidades.hasTransport(NetworkCapabilities.TRANSPORT_ETHERNET) -> "Rede cabeada"
            else -> "Internet"
        }
        return EstadoRede(tipo, portalAcessivel = null)
    }

    /** Confere se o portal responde (qualquer resposta HTTP conta como acessível). Devolve o motivo da falha. */
    suspend fun portalResponde(): Pair<Boolean, String?> = withContext(Dispatchers.IO) {
        try {
            val conexao = URL(BuildConfig.PORTAL_URL).openConnection() as HttpURLConnection
            conexao.connectTimeout = 10_000
            conexao.readTimeout = 10_000
            conexao.instanceFollowRedirects = false
            conexao.requestMethod = "GET"
            val codigo = conexao.responseCode
            conexao.disconnect()
            (codigo in 100..599) to null
        } catch (e: Exception) {
            false to motivoDa(e)
        }
    }

    /** Explica a falha de rede em português (aparece no app para facilitar o suporte). */
    fun motivoDa(e: Throwable): String {
        val causas = generateSequence(e) { it.cause }.toList()
        return when {
            causas.any { it is javax.net.ssl.SSLHandshakeException || it is java.security.cert.CertificateException } ->
                "Certificado do portal não reconhecido por este aparelho (${causas.last().javaClass.simpleName})."
            causas.any { it is java.net.UnknownHostException } -> "Endereço do portal não encontrado (DNS)."
            causas.any { it is java.net.SocketTimeoutException } -> "O portal demorou demais para responder."
            causas.any { it is java.net.ConnectException } -> "Conexão recusada pelo portal ou pelo firewall."
            else -> "${e.javaClass.simpleName}: ${e.message ?: "sem detalhe"}"
        }
    }
}
