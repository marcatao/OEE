package br.com.alumbra.oee.sessao

import android.content.Context
import android.content.SharedPreferences
import android.util.Base64
import androidx.security.crypto.EncryptedSharedPreferences
import androidx.security.crypto.MasterKey
import org.json.JSONObject
import java.security.MessageDigest
import java.security.SecureRandom

/** Usuário logado no app (o que o portal devolve em /api/app/eu). */
data class UsuarioApp(
    val nome: String,
    val primeiroNome: String,
    val email: String,
    val perfis: List<String>,
    val unidades: List<String>,
    val operador: Boolean,
    val timeline: Boolean,
    val mantenedor: Boolean,
    val aprovarOs: Boolean,
    val solicitarOs: Boolean,
    /** 0.30.0+: função Ordens de serviço (mantenedor ou Solicitante). Portal antigo: = [mantenedor]. */
    val ordensServico: Boolean = mantenedor,
    /** 0.30.0+: o alerta de SS toca (cadastro de mantenedor ATIVO; só as SS da unidade dele). Portal antigo: = [mantenedor]. */
    val alertaSs: Boolean = mantenedor,
    /** 0.31.0+: alerta de escalonamento (Gestor de Manutenção e Diretor Industrial): toca até "Ciente". */
    val alertaEscalonamento: Boolean = false,
    /** 0.30.0+: só solicitante (vê as SS/OS dele e do centro de custo e abre SS; não avalia nem aponta). */
    val soSolicitante: Boolean = false,
    // Perfil (0.27.0+): dados do "Meu perfil" do portal e a foto.
    val id: Int = 0,
    val setor: String? = null,
    val cargo: String? = null,
    val departamento: String? = null,
    val celular: String? = null,
    val emailContato: String? = null,
    val matricula: String? = null,
    val temFoto: Boolean = false,
    val fotoVersao: String? = null,
    /** Horário de acesso de hoje (operador/mantenedor): null = sem limite. */
    val horarioAcesso: HorarioAcesso? = null,
) {
    companion object {
        fun deJson(json: JSONObject): UsuarioApp {
            val u = json.getJSONObject("usuario")
            val funcoes = u.optJSONObject("funcoes") ?: JSONObject()
            val perfis = u.optJSONArray("perfis")
            val unidades = u.optJSONArray("unidades")
            return UsuarioApp(
                nome = u.optString("nome"),
                primeiroNome = u.optString("primeiro_nome", u.optString("nome")),
                email = u.optString("email"),
                perfis = List(perfis?.length() ?: 0) { perfis!!.getJSONObject(it).optString("rotulo") },
                unidades = List(unidades?.length() ?: 0) { unidades!!.getString(it) },
                operador = funcoes.optBoolean("operador"),
                timeline = funcoes.optBoolean("timeline"),
                mantenedor = funcoes.optBoolean("mantenedor"),
                aprovarOs = funcoes.optBoolean("aprovar_os"),
                solicitarOs = funcoes.optBoolean("solicitar_os"),
                ordensServico = if (funcoes.has("ordens_servico")) funcoes.optBoolean("ordens_servico") else funcoes.optBoolean("mantenedor"),
                alertaSs = if (funcoes.has("alerta_ss")) funcoes.optBoolean("alerta_ss") else funcoes.optBoolean("mantenedor"),
                soSolicitante = funcoes.optBoolean("so_solicitante"),
                alertaEscalonamento = funcoes.optBoolean("alerta_escalonamento"),
                id = u.optInt("id"),
                setor = u.texto("setor"),
                cargo = u.texto("cargo"),
                departamento = u.texto("departamento"),
                celular = u.texto("celular"),
                emailContato = u.texto("email_contato"),
                matricula = u.texto("matricula"),
                temFoto = u.optBoolean("tem_foto"),
                fotoVersao = u.texto("foto_versao"),
                horarioAcesso = json.optJSONObject("horario_acesso")?.takeIf { it.optBoolean("limitado") }?.let {
                    HorarioAcesso(
                        permitido = it.optBoolean("permitido", true),
                        ate = it.texto("ate")?.let(::instanteIso),
                        liberaEm = it.texto("libera_em")?.let(::instanteIso),
                        mensagem = it.texto("mensagem"),
                    )
                },
            )
        }
    }
}

/**
 * Horário em que o operador/mantenedor pode usar o app (HorarioAcessoApp do portal): do início do turno − 2 h até o fim
 * + 2 h, ou o dia todo em dia de hora extra. Passou de [ate], o app confere no portal e encerra a sessão.
 */
data class HorarioAcesso(val permitido: Boolean, val ate: Long?, val liberaEm: Long?, val mensagem: String?)

/** Texto do JSON sem "null" nem vazio. */
fun JSONObject.texto(chave: String): String? =
    if (isNull(chave)) null else optString(chave).takeIf { it.isNotBlank() && it != "null" }

/** Data ISO 8601 do portal (com fuso) → milissegundos; inválida = null. */
fun instanteIso(texto: String): Long? = runCatching { java.time.OffsetDateTime.parse(texto).toInstant().toEpochMilli() }.getOrNull()

/**
 * Sessão do app, guardada criptografada no celular: token da API, dados do usuário e a hora da última sincronização
 * com o portal. O mesmo celular serve a várias pessoas, uma de cada vez (troca só pelo "Sair").
 */
class Sessao(contexto: Context) {

    private val prefs: SharedPreferences = EncryptedSharedPreferences.create(
        contexto,
        "sessao_oee",
        MasterKey.Builder(contexto).setKeyScheme(MasterKey.KeyScheme.AES256_GCM).build(),
        EncryptedSharedPreferences.PrefKeyEncryptionScheme.AES256_SIV,
        EncryptedSharedPreferences.PrefValueEncryptionScheme.AES256_GCM,
    )

    val token: String? get() = prefs.getString("token", null)

    val usuario: UsuarioApp?
        get() = prefs.getString("usuario", null)?.let { runCatching { UsuarioApp.deJson(JSONObject(it)) }.getOrNull() }

    /** Hora (relógio do celular, em ms) da última conversa bem-sucedida com o portal. */
    val ultimaSincronizacao: Long get() = prefs.getLong("ultima_sincronizacao", 0L)

    val horasOffline: Int get() = prefs.getInt("horas_offline", 48)

    /** Passou do limite sem sincronizar (ou o relógio do celular voltou para trás): o app bloqueia. */
    fun bloqueadaPorTempo(agora: Long = System.currentTimeMillis()): Boolean {
        val ultima = ultimaSincronizacao
        return ultima == 0L || agora < ultima || agora - ultima > horasOffline * 3_600_000L
    }

    fun gravarLogin(token: String, resposta: JSONObject) {
        prefs.edit().putString("token", token).apply()
        gravarSincronizacao(resposta)
    }

    /** Resposta de /api/app/eu (ou do login): atualiza o usuário e marca a sincronização. */
    fun gravarSincronizacao(resposta: JSONObject) {
        prefs.edit()
            .putString("usuario", resposta.toString())
            .putInt("horas_offline", resposta.optInt("horas_offline", 48))
            .putLong("ultima_sincronizacao", System.currentTimeMillis())
            .apply()
    }

    /** Encerramento de apontamento de OS ainda não confirmado pelo portal (JSON de EncerramentoPendente). */
    var encerramentoPendente: String?
        get() = prefs.getString("encerramento_pendente", null)
        set(valor) {
            prefs.edit().apply { if (valor == null) remove("encerramento_pendente") else putString("encerramento_pendente", valor) }.apply()
        }

    /** Máquina aberta na tela do operador (o serviço de alertas vigia a parada sem motivo dela). 0 = nenhuma. */
    var maquinaVigiada: Int
        get() = prefs.getInt("maquina_vigiada", 0)
        set(valor) {
            prefs.edit().putInt("maquina_vigiada", valor).apply()
        }

    /** Último início (GET /api/app/inicio) guardado: sem rede, a tela mostra o que veio por último. */
    var inicioGuardado: String?
        get() = prefs.getString("inicio", null)
        set(valor) {
            prefs.edit().apply { if (valor == null) remove("inicio") else putString("inicio", valor) }.apply()
        }

    fun sair() {
        prefs.edit().clear().apply()
    }

    /**
     * O portal recusou o token com o app fechado (serviço de alertas): encerra a sessão aqui mesmo, para o celular não
     * continuar chamando o portal com o token recusado, e guarda o motivo para a tela de entrada mostrar.
     */
    fun encerrarPorRecusa(motivo: String) {
        prefs.edit().clear().putString("motivo_saida", motivo.ifBlank { "Entre de novo no aplicativo." }).apply()
    }

    /** Motivo de um encerramento feito com o app fechado (lido uma vez). */
    fun lerMotivoSaida(): String? = prefs.getString("motivo_saida", null)?.also { prefs.edit().remove("motivo_saida").apply() }

    // --- Login pelo portal (como o PKCE): o segredo fica no celular; o portal recebe só o hash dele. ---

    fun novoVerificador(): String {
        val bytes = ByteArray(48).also { SecureRandom().nextBytes(it) }
        val verificador = Base64.encodeToString(bytes, Base64.URL_SAFE or Base64.NO_WRAP or Base64.NO_PADDING)
        prefs.edit().putString("verificador", verificador).apply()
        return verificador
    }

    fun verificadorPendente(): String? = prefs.getString("verificador", null)

    fun limparVerificador() {
        prefs.edit().remove("verificador").apply()
    }

    companion object {
        fun desafioDe(verificador: String): String {
            val hash = MessageDigest.getInstance("SHA-256").digest(verificador.toByteArray(Charsets.US_ASCII))
            return Base64.encodeToString(hash, Base64.URL_SAFE or Base64.NO_WRAP or Base64.NO_PADDING)
        }
    }
}
