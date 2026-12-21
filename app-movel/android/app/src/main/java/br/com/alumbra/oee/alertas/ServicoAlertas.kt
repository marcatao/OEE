package br.com.alumbra.oee.alertas

import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.Service
import android.content.Context
import android.content.Intent
import android.content.pm.ServiceInfo
import android.media.AudioAttributes
import android.media.RingtoneManager
import android.net.wifi.WifiManager
import android.os.Build
import android.os.IBinder
import android.os.PowerManager
import androidx.core.app.NotificationCompat
import androidx.core.app.ServiceCompat
import androidx.core.content.ContextCompat
import br.com.alumbra.oee.MainActivity
import br.com.alumbra.oee.R
import br.com.alumbra.oee.api.ErroApi
import br.com.alumbra.oee.maquinas.Alarme
import br.com.alumbra.oee.os.RepositorioOs
import br.com.alumbra.oee.sessao.Sessao
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.cancel
import kotlinx.coroutines.delay
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch

/**
 * Alertas com o app FECHADO e a tela DESLIGADA (serviço em primeiro plano, com notificação fixa), SÓ para
 * mantenedores: SS esperando alguém avaliar — toca até o primeiro aprovar ou cancelar; SS de máquina parada toca forte, acende a
 * tela e abre o app por cima da tela de bloqueio. Os alertas das máquinas (parada sem motivo, sem OP) NÃO tocam com o
 * app fechado: só com a tela daquela máquina aberta.
 * Consulta o portal a cada [INTERVALO_MS]. Com o app na frente, quem toca é o próprio app (o serviço só consulta).
 */
class ServicoAlertas : Service() {

    private val escopo = CoroutineScope(SupervisorJob() + Dispatchers.IO)
    private var laco: Job? = null
    private var toque: Job? = null
    private var toqueEscalonamento: Job? = null
    private lateinit var sessao: Sessao
    private lateinit var alarme: Alarme
    private var travaCpu: PowerManager.WakeLock? = null
    private var travaWifi: WifiManager.WifiLock? = null

    override fun onBind(intent: Intent?): IBinder? = null

    override fun onCreate() {
        super.onCreate()
        sessao = Sessao(this)
        alarme = Alarme(this)
        criarCanais(this)
    }

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        if (intent?.action == ACAO_CIENTE) {
            // "Ciente" na notificação do escalonamento: grava no portal e o aviso para de tocar para esta pessoa.
            val id = intent.getIntExtra(EXTRA_ID, 0)
            escopo.launch {
                val restantes = runCatching { RepositorioEscalonamento { sessao.token }.ciente(id) }.getOrNull()
                if (restantes != null) atualizarEscalonamento(restantes)
            }
            return START_STICKY
        }
        if (intent?.action == ACAO_SILENCIAR) {
            silenciadoAte = System.currentTimeMillis() + 180_000
            pararToque()
            return START_STICKY
        }
        ServiceCompat.startForeground(
            this, ID_FIXA, notificacaoFixa("Vigiando as solicitações de serviço (SS)."),
            if (Build.VERSION.SDK_INT >= 34) ServiceInfo.FOREGROUND_SERVICE_TYPE_SPECIAL_USE else 0,
        )
        if (sessao.token == null) {
            parar()
            return START_NOT_STICKY
        }
        segurarCpuEWifi()
        Despertador.agendar(this) // religa o serviço se o sistema o matar
        if (laco?.isActive != true) laco = escopo.launch { vigiar() }
        if (intent?.action == ACAO_TESTE) {
            escopo.launch {
                delay(15_000)
                mostrarAlerta("Teste de alarme", "Se você está ouvindo com a tela apagada, os alertas estão funcionando.", true)
                repeat(4) { alarme.urgente(); delay(3_000) }
                cancelarAlerta()
            }
        }
        return START_STICKY
    }

    override fun onDestroy() {
        escopo.cancel()
        alarme.liberar()
        travaCpu?.takeIf { it.isHeld }?.release()
        travaWifi?.takeIf { it.isHeld }?.release()
        super.onDestroy()
    }

    private suspend fun vigiar() {
        val os = RepositorioOs { sessao.token }
        while (escopo.isActive) {
            val usuario = sessao.usuario
            if (sessao.token == null || usuario == null) {
                parar()
                return
            }
            var urgente = false
            var aviso = false
            var titulo: String? = null
            var texto: String? = null
            if (!usuario.alertaSs && !usuario.alertaEscalonamento) {
                parar()
                return
            }
            // Escalonamento (0.31.0+): independe do app estar na frente e do "Silenciar" das SS; toca até "Ciente".
            if (usuario.alertaEscalonamento) {
                try {
                    atualizarEscalonamento(RepositorioEscalonamento { sessao.token }.pendentes())
                } catch (e: ErroApi) {
                    if (e.semAcesso) return encerrarPorRecusa(e)
                } catch (e: Exception) {
                    // Resposta inesperada: tenta de novo no próximo ciclo.
                }
            }
            try {
                if (usuario.alertaSs) {
                    val pendentes = os.alerta() // sem as que ele recusou e sem as já assumidas
                    if (pendentes.isNotEmpty()) {
                        val parada = pendentes.filter { it.maquinaParada }
                        urgente = parada.isNotEmpty()
                        aviso = !urgente
                        titulo = if (urgente) "SS DE MÁQUINA PARADA" else "Nova solicitação de serviço"
                        texto = (parada.ifEmpty { pendentes }).joinToString(" · ") { listOfNotNull(it.maquina, it.titulo).joinToString(": ") } +
                            " — toque para ver e avaliar"
                    }
                }
            } catch (e: ErroApi) {
                if (e.semAcesso) return encerrarPorRecusa(e)
                // Sem rede: tenta de novo no próximo ciclo.
            } catch (e: Exception) {
                // Resposta inesperada: não deixa a vigia morrer; tenta de novo no próximo ciclo.
            }

            when {
                titulo == null -> {
                    pararToque()
                    cancelarAlerta()
                }
                System.currentTimeMillis() < silenciadoAte -> pararToque()
                appNaFrente -> pararToque() // o app na frente já mostra e toca
                else -> {
                    mostrarAlerta(titulo, texto.orEmpty(), urgente)
                    tocar(urgente || aviso, urgente)
                }
            }
            delay(INTERVALO_MS)
        }
    }

    /**
     * Toca em laço. A CADA toque das SS confere no portal se ainda há SS para este usuário: se outro mantenedor assumiu
     * (ou ele recusou), para na hora e tira o aviso.
     */
    private fun tocar(tocar: Boolean, urgente: Boolean) {
        if (!tocar) return pararToque()
        if (toque?.isActive == true) return
        val os = RepositorioOs { sessao.token }
        val usuario = sessao.usuario
        toque = escopo.launch {
            var forte = urgente
            while (isActive) {
                if (usuario != null && usuario.alertaSs) {
                    val atuais = runCatching { os.alerta() }.getOrNull()
                    if (atuais != null && atuais.isEmpty()) {
                        cancelarAlerta()
                        break
                    }
                    if (atuais != null) forte = atuais.any { it.maquinaParada }
                }
                if (System.currentTimeMillis() < silenciadoAte || appNaFrente) break
                if (forte) alarme.urgente() else alarme.aviso()
                delay(if (forte) 3_000 else 6_000)
            }
            toque = null
        }
    }

    private fun pararToque() {
        toque?.cancel()
        toque = null
    }

    /**
     * Escalonamento: com aviso em aberto, mostra a notificação (com "Ciente") e toca em laço; a cada toque confere no
     * portal e para quando a lista vem vazia (Ciente, SS atendida ou OS concluída). Lista vazia: tira o aviso.
     */
    private fun atualizarEscalonamento(lista: List<EscalonamentoApp>) {
        if (lista.isEmpty()) {
            toqueEscalonamento?.cancel()
            toqueEscalonamento = null
            getSystemService(NotificationManager::class.java).cancel(ID_ESCALONAMENTO)
            return
        }
        mostrarEscalonamento(lista)
        if (toqueEscalonamento?.isActive == true) return
        val repositorio = RepositorioEscalonamento { sessao.token }
        toqueEscalonamento = escopo.launch {
            while (isActive) {
                val atuais = runCatching { repositorio.pendentes() }.getOrNull()
                if (atuais != null && atuais.isEmpty()) {
                    getSystemService(NotificationManager::class.java).cancel(ID_ESCALONAMENTO)
                    break
                }
                if (atuais != null) mostrarEscalonamento(atuais)
                alarme.urgente()
                delay(4_000)
            }
            toqueEscalonamento = null
        }
    }

    private fun mostrarEscalonamento(lista: List<EscalonamentoApp>) {
        val primeiro = lista.first()
        val abrir = PendingIntent.getActivity(
            this, 3, Intent(this, MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_SINGLE_TOP),
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE,
        )
        val ciente = PendingIntent.getService(
            this, 4, Intent(this, ServicoAlertas::class.java).setAction(ACAO_CIENTE).putExtra(EXTRA_ID, primeiro.id),
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE,
        )
        val texto = "${primeiro.limite} · ${primeiro.texto}" + if (lista.size > 1) "\n+ ${lista.size - 1} outro(s) aviso(s)" else ""
        val n = NotificationCompat.Builder(this, CANAL_URGENTE)
            .setSmallIcon(R.drawable.ic_maquina)
            .setContentTitle(primeiro.titulo)
            .setContentText(texto)
            .setStyle(NotificationCompat.BigTextStyle().bigText(texto))
            .setPriority(NotificationCompat.PRIORITY_MAX)
            .setCategory(NotificationCompat.CATEGORY_ALARM)
            .setColor(ContextCompat.getColor(this, R.color.icone_fundo))
            .setContentIntent(abrir)
            .addAction(0, "Ciente", ciente)
            .setOnlyAlertOnce(true)
            .setOngoing(true)
            .build()
        getSystemService(NotificationManager::class.java).notify(ID_ESCALONAMENTO, n)
    }

    private fun mostrarAlerta(titulo: String, texto: String, urgente: Boolean) {
        val abrir = PendingIntent.getActivity(
            this, 1, Intent(this, MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_SINGLE_TOP),
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE,
        )
        val silenciar = PendingIntent.getService(
            this, 2, Intent(this, ServicoAlertas::class.java).setAction(ACAO_SILENCIAR),
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE,
        )
        val n = NotificationCompat.Builder(this, if (urgente) CANAL_URGENTE else CANAL_AVISO)
            .setSmallIcon(R.drawable.ic_maquina)
            .setContentTitle(titulo)
            .setContentText(texto)
            .setStyle(NotificationCompat.BigTextStyle().bigText(texto))
            .setPriority(if (urgente) NotificationCompat.PRIORITY_MAX else NotificationCompat.PRIORITY_HIGH)
            .setCategory(NotificationCompat.CATEGORY_ALARM)
            .setColor(ContextCompat.getColor(this, R.color.icone_fundo))
            .setContentIntent(abrir)
            .setFullScreenIntent(abrir, urgente) // acende a tela e abre por cima do bloqueio
            .addAction(0, "Silenciar 3 min", silenciar)
            .setOnlyAlertOnce(true)
            .setOngoing(urgente)
            .build()
        getSystemService(NotificationManager::class.java).notify(ID_ALERTA, n)
    }

    private fun cancelarAlerta() {
        getSystemService(NotificationManager::class.java).cancel(ID_ALERTA)
    }

    private fun notificacaoFixa(texto: String): Notification {
        val abrir = PendingIntent.getActivity(this, 0, Intent(this, MainActivity::class.java), PendingIntent.FLAG_IMMUTABLE)
        return NotificationCompat.Builder(this, CANAL_SERVICO)
            .setSmallIcon(R.drawable.ic_maquina)
            .setContentTitle("OEE Alumbra")
            .setContentText(texto)
            .setOngoing(true)
            .setPriority(NotificationCompat.PRIORITY_LOW)
            .setContentIntent(abrir)
            .setForegroundServiceBehavior(NotificationCompat.FOREGROUND_SERVICE_IMMEDIATE)
            .build()
    }

    /** CPU e Wi-Fi ligados com a tela apagada, para continuar consultando o portal. */
    private fun segurarCpuEWifi() {
        if (travaCpu == null) {
            travaCpu = getSystemService(PowerManager::class.java).newWakeLock(PowerManager.PARTIAL_WAKE_LOCK, "oee:alertas")
                .apply { setReferenceCounted(false); acquire() }
        }
        if (travaWifi == null) {
            @Suppress("DEPRECATION")
            val modo = if (Build.VERSION.SDK_INT >= 29) WifiManager.WIFI_MODE_FULL_LOW_LATENCY else WifiManager.WIFI_MODE_FULL_HIGH_PERF
            travaWifi = applicationContext.getSystemService(WifiManager::class.java).createWifiLock(modo, "oee:alertas")
                .apply { setReferenceCounted(false); acquire() }
        }
    }

    /**
     * O portal recusou o token (sessão vencida, revogada, fora do horário ou "Permite mobile" desmarcado): encerra a
     * sessão no celular e desliga o despertador. Antes, só o serviço parava e o despertador o religava a cada 15 min
     * com o mesmo token — um 401 atrás do outro no Controle de APIs.
     */
    private fun encerrarPorRecusa(e: ErroApi) {
        Despertador.cancelar(this)
        sessao.encerrarPorRecusa(e.message.orEmpty())
        toqueEscalonamento?.cancel()
        getSystemService(NotificationManager::class.java).cancel(ID_ESCALONAMENTO)
        parar()
    }

    private fun parar() {
        pararToque()
        cancelarAlerta()
        ServiceCompat.stopForeground(this, ServiceCompat.STOP_FOREGROUND_REMOVE)
        stopSelf()
    }

    companion object {
        const val INTERVALO_MS = 20_000L
        private const val ID_FIXA = 10
        private const val ID_ALERTA = 11
        private const val CANAL_SERVICO = "servico"
        private const val CANAL_URGENTE = "maquina_parada"
        private const val CANAL_AVISO = "nova_ss"
        private const val ACAO_SILENCIAR = "br.com.alumbra.oee.SILENCIAR"
        private const val ACAO_TESTE = "br.com.alumbra.oee.TESTE"
        private const val ACAO_CIENTE = "br.com.alumbra.oee.CIENTE_ESCALONAMENTO"
        private const val EXTRA_ID = "escalonamento_id"
        private const val ID_ESCALONAMENTO = 12

        /** O app está na frente? (ele mesmo toca; o serviço só consulta) */
        @Volatile var appNaFrente = false

        @Volatile private var silenciadoAte = 0L

        fun iniciar(contexto: Context) {
            ContextCompat.startForegroundService(contexto, Intent(contexto, ServicoAlertas::class.java))
        }

        fun parar(contexto: Context) {
            Despertador.cancelar(contexto)
            contexto.stopService(Intent(contexto, ServicoAlertas::class.java))
        }

        /** Toca um alarme de teste daqui a 15 s (para conferir com a tela apagada). */
        fun testar(contexto: Context) {
            ContextCompat.startForegroundService(contexto, Intent(contexto, ServicoAlertas::class.java).setAction(ACAO_TESTE))
        }

        fun criarCanais(contexto: Context) {
            val nm = contexto.getSystemService(NotificationManager::class.java)
            val somAlarme = RingtoneManager.getDefaultUri(RingtoneManager.TYPE_ALARM)
            val atributos = AudioAttributes.Builder().setUsage(AudioAttributes.USAGE_ALARM)
                .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION).build()
            nm.createNotificationChannel(NotificationChannel(CANAL_SERVICO, "Vigia de alertas", NotificationManager.IMPORTANCE_LOW).apply {
                description = "Notificação fixa enquanto o app vigia os alertas."
            })
            nm.createNotificationChannel(NotificationChannel(CANAL_URGENTE, "Máquina parada", NotificationManager.IMPORTANCE_HIGH).apply {
                description = "SS de máquina parada e parada sem motivo."
                setSound(somAlarme, atributos)
                enableVibration(true)
                vibrationPattern = longArrayOf(0, 500, 200, 500)
                lockscreenVisibility = Notification.VISIBILITY_PUBLIC
                setBypassDnd(true)
            })
            nm.createNotificationChannel(NotificationChannel(CANAL_AVISO, "Nova SS", NotificationManager.IMPORTANCE_HIGH).apply {
                description = "Solicitação de serviço esperando um mantenedor."
                enableVibration(true)
                lockscreenVisibility = Notification.VISIBILITY_PUBLIC
            })
        }
    }
}
