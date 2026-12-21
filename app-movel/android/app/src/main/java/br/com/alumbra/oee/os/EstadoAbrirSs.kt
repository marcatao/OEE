package br.com.alumbra.oee.os

import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue

/**
 * Estado e regras do formulário de abertura da SS no app — as MESMAS do formulário do portal
 * (resources/views/manutencao/solicitacoes/_campos.blade.php):
 * - unidade: só as em que o usuário é Solicitante; com uma só, já vem escolhida (e o campo some);
 * - área executante: as da unidade (e as de "Todas"); com uma só, já vem escolhida (e o campo some);
 * - o chamado é para: máquina (sempre) ou, nas unidades que aceitam, ativo, ferramenta/molde ou item de TI — um só;
 * - componente ("submáquina"): só com a máquina (com ou sem ela escolhida), todos os da unidade;
 * - local (sala, banheiro…): em todas as unidades, sozinho ou junto do recurso; padrão "Sem local específico";
 * - centro de custo: o da máquina (travado); sem máquina, o escolhido; sugestão = o do ativo/item, senão o do solicitante;
 * - solicitante: quem está logado, ou outro Solicitante da unidade — trocar só nas unidades em que o login tem cadastro
 *   de mantenedor ativo ([podeTrocarSolicitante]; o portal confere); trocar para uma unidade sem isso volta para ele;
 * - título, tipo, prioridade, máquina parada, risco à integridade, descrição e fotos/vídeos.
 */
/** Nomes das unidades (para o aviso quando a unidade não está entre as do usuário). */
private val NOMES_UNIDADES = mapOf("manutencao" to "Manutenção", "tecnologia" to "Tecnologia", "ferramentaria" to "Ferramentaria", "ambos" to "Todas")

class EstadoAbrirSs(val form: FormularioSs) {
    var unidade by mutableStateOf<String?>(form.unidades.singleOrNull()?.valor)
        private set
    var area by mutableStateOf<AreaForm?>(null)
    /** "O chamado é para:" (0.27.0): null = ainda não escolhido (obrigatório); Tecnologia começa no item de TI. */
    var tipoRecurso by mutableStateOf<TipoRecurso?>(if (form.chamadoPara == null) TipoRecurso.MAQUINA else null)
        private set
    var recurso by mutableStateOf<RecursoForm?>(null)
        private set

    /** Componente ("submáquina"): só com o recurso máquina, com ou sem a máquina; todos os da unidade. */
    var componente by mutableStateOf<RecursoForm?>(null)
        private set
    /** Local (sala, banheiro…, 0.21.0): em todas as unidades, sozinho ou junto do recurso; null = sem local específico. */
    var local by mutableStateOf<RecursoForm?>(null)
        private set
    var solicitante by mutableStateOf(form.solicitante)
        private set
    /** Revisão ("Avaliar SS"): o solicitante é o da SS e não volta para quem está logado. */
    private var revisao = false
    var centroCusto by mutableStateOf<String?>(null)
        private set
    private var ccEscolhidoAMao = false
    var titulo by mutableStateOf("")
    var descricao by mutableStateOf("")
    var tipo by mutableStateOf(form.tipos.firstOrNull { it.valor == "corretiva" }?.valor ?: form.tipos.firstOrNull()?.valor ?: "corretiva")
    var prioridade by mutableStateOf(form.prioridades.firstOrNull { it.valor == "baixa" }?.valor ?: form.prioridades.firstOrNull()?.valor ?: "baixa")
    var maquinaParada by mutableStateOf(false)
    var riscoIntegridade by mutableStateOf(false)

    /** Prazo de entrega (AAAA-MM-DD; 0.32.0, só na Ferramentaria, opcional): nunca no passado — o da SS revisada vale. */
    var prazoEntrega by mutableStateOf<String?>(null)
    private var prazoDaSs: String? = null

    /** Revisão de SS antiga com a ferramenta da SH4 (Protheus): continua com ela (vai em `ferramenta_id`). */
    private var recursoSh4 = false

    /** Tipos da unidade escolhida (Ferramentaria = Corretiva, Troca de formação, Andamento), a regra do portal. */
    val tipos: List<Opcao> get() = form.tiposDa(unidade)

    /** Passo "Qual o prazo para entrega?" (Ferramentaria). */
    val temPrazo: Boolean get() = form.temPrazo(unidade)

    /** Sem o campo Local nesta unidade (Ferramentaria). */
    val semLocal: Boolean get() = form.semLocal(unidade)

    /** Uma opção só em "O chamado é para:" (Ferramentaria = Ferramenta / molde): já escolhida e travada, como no portal. */
    val recursoTravado: Boolean get() = form.chamadoPara != null && tiposRecurso.size == 1
    private var tipoDaSs: String? = null

    /** Sugestões do título para o que está escolhido (unidade, máquina e local), a mesma regra do portal. */
    val sugestoes: List<String>
        get() = form.sugestoesPara(unidade, recurso?.id?.takeIf { tipoRecurso == TipoRecurso.MAQUINA }, local?.id)
    val anexos = mutableStateListOf<AnexoSs>()

    /** Depois do primeiro "Enviar": os campos que faltam ficam em vermelho. */
    var mostrarFaltas by mutableStateOf(false)

    init {
        escolherUnidade(unidade)
    }

    /** Pode abrir em nome de outra pessoa na unidade escolhida? (a mesma regra do portal) */
    val podeTrocarSolicitante: Boolean
        get() = unidade != null && (form.unidadesTrocarSolicitante?.contains(unidade) ?: true)

    /**
     * Quem está logado pode ser o solicitante nesta unidade? (é Solicitante dela). Mantenedor ativo que não é: abre só
     * em nome de um Solicitante da unidade (a escolha é obrigatória; a mesma regra do portal).
     */
    val podeSerEuMesmo: Boolean
        get() = unidade == null || (form.unidadesEuMesmo?.contains(unidade) ?: true)

    val areas: List<AreaForm> get() = form.areasDa(unidade)
    val tiposRecurso: List<TipoRecurso> get() = form.tiposDeRecurso(unidade)
    val itensRecurso: List<RecursoForm> get() = tipoRecurso?.let { form.itensDe(it, unidade) }.orEmpty()

    /** O tipo escolhido tem lista própria (máquina, ativo, ferramenta, item de TI)? "Serviço geral" não tem. */
    val temCampoRecurso: Boolean get() = tipoRecurso != null && tipoRecurso != TipoRecurso.GERAL

    /** "Oferece risco à integridade" não vale nesta unidade (Tecnologia). */
    val semRisco: Boolean get() = form.semRisco(unidade)
    val componentes: List<RecursoForm> get() = if (tipoRecurso == TipoRecurso.MAQUINA) form.componentesDa(unidade) else emptyList()
    val locais: List<RecursoForm> get() = form.locaisDa(unidade)

    /** Com máquina que tem centro de custo, o CC é o dela e não muda (regra do portal). */
    val ccTravado: String? get() = recurso?.takeIf { tipoRecurso == TipoRecurso.MAQUINA }?.centroCusto?.takeIf { it.isNotBlank() }
    val ccEfetivo: String? get() = ccTravado ?: centroCusto
    val rotuloCc: String? get() = ccEfetivo?.let { cc -> form.centrosCusto.firstOrNull { it.valor == cc }?.rotulo ?: cc }

    val bytesAnexos: Long get() = anexos.sumOf { it.tamanho }

    fun escolherUnidade(nova: String?) {
        unidade = nova
        area = areas.singleOrNull() ?: area?.takeIf { a -> areas.any { it.id == a.id } }
        if (tipoRecurso !in tiposRecurso) {
            // Uma opção só (Ferramentaria): já escolhida, como no portal.
            tipoRecurso = form.recursoPadrao(unidade)?.takeIf { it in tiposRecurso } ?: tiposRecurso.singleOrNull()?.takeIf { form.chamadoPara != null }
            recursoSh4 = false
        }
        if (semRisco) riscoIntegridade = false
        // Tipo: só os da unidade (o que a SS já é fica); fora da lista = o primeiro (a mesma regra do portal).
        if (tipos.none { it.valor == tipo } && tipo != tipoDaSs) tipo = tipos.firstOrNull { it.valor == "corretiva" }?.valor ?: tipos.firstOrNull()?.valor ?: tipo
        if (!temPrazo) prazoEntrega = null
        recurso = recurso?.takeIf { r -> itensRecurso.any { it.id == r.id } }
        componente = componente?.takeIf { c -> componentes.any { it.id == c.id } }
        local = local?.takeIf { l -> locais.any { it.id == l.id } }
        if (!revisao) {
            val souEu = solicitante?.id == form.solicitante?.id
            when {
                !podeSerEuMesmo && souEu -> solicitante = null // escolher um Solicitante da unidade
                !podeTrocarSolicitante && !souEu -> solicitante = form.solicitante
                podeSerEuMesmo && solicitante == null -> solicitante = form.solicitante
            }
        }
        sugerirCc()
    }

    /** Local com CC: passa a ser a sugestão se o CC não vem da máquina, do ativo ou do item de TI (pode trocar), como no portal. */
    fun escolherLocal(novo: RecursoForm?) {
        local = novo
        if (novo != null && !novo.centroCusto.isNullOrBlank() && ccDoRecurso() == null) ccEscolhidoAMao = false
        sugerirCc()
    }

    private fun ccDoRecurso(): String? = recurso?.takeIf { tipoRecurso != TipoRecurso.MAQUINA }?.centroCusto?.takeIf { it.isNotBlank() }

    private fun precisaEscolha(t: TipoRecurso?) = t == TipoRecurso.ATIVO || t == TipoRecurso.FERRAMENTA || t == TipoRecurso.ITEM_TI

    fun escolherTipoRecurso(novo: TipoRecurso?) {
        if (novo == tipoRecurso) return
        tipoRecurso = novo
        recurso = null
        recursoSh4 = false
        if (novo != TipoRecurso.MAQUINA) componente = null
        sugerirCc()
    }

    fun escolherComponente(novo: RecursoForm?) {
        componente = novo
    }

    fun escolherRecurso(novo: RecursoForm?) {
        recurso = novo
        recursoSh4 = false // escolheu da lista (ferramenta/molde do portal): a SH4 da SS antiga deixa de valer
        // Ativo ou item de TI com CC: passa a ser a sugestão (pode trocar), como no portal.
        if (novo != null && tipoRecurso != TipoRecurso.MAQUINA && !novo.centroCusto.isNullOrBlank()) ccEscolhidoAMao = false
        sugerirCc()
    }

    fun escolherSolicitante(nova: PessoaApp) {
        solicitante = nova
        sugerirCc()
    }

    fun escolherCentroCusto(codigo: String?) {
        centroCusto = codigo
        ccEscolhidoAMao = codigo != null
    }

    /** Sem escolha à mão: o CC do ativo/item de TI, senão o do local, senão o do solicitante, senão o de quem está logado (se existir na lista). */
    private fun sugerirCc() {
        if (ccEscolhidoAMao) return
        val sugestao = ccDoRecurso() ?: local?.centroCusto?.takeIf { it.isNotBlank() }
            ?: solicitante?.centroCusto ?: form.centroCustoUsuario
        centroCusto = sugestao?.takeIf { cc -> form.centrosCusto.any { it.valor == cc } }
    }

    /**
     * Revisão da SS pelo aprovador ("Avaliar SS"): começa com os valores da SS. O centro de custo dela vale como escolhido
     * (não é trocado pela sugestão); recurso que não está na lista do aprovador entra com o texto da SS.
     */
    fun carregar(c: CamposSs, textoRecurso: String? = null) {
        revisao = true
        tipoDaSs = c.tipo
        solicitante = c.solicitante ?: solicitante
        escolherUnidade(c.unidade?.takeIf { u -> form.unidades.any { it.valor == u } } ?: unidade)
        area = areas.firstOrNull { it.id == c.areaId } ?: form.areas.firstOrNull { it.id == c.areaId } ?: area
        tipoRecurso = TipoRecurso.entries.firstOrNull { it.chave == c.recursoTipo } ?: TipoRecurso.MAQUINA
        recursoSh4 = c.ferramentaSh4 && tipoRecurso == TipoRecurso.FERRAMENTA && form.usaMolde
        recurso = c.recursoId?.let { id ->
            // A ferramenta da SH4 não está na lista dos moldes do portal (o mesmo id seria outro cadastro).
            (if (recursoSh4) null else itensRecurso.firstOrNull { it.id == id })
                ?: RecursoForm(id, textoRecurso?.substringBefore(" · ")?.trim() ?: "#$id", textoRecurso?.substringAfter(" · ", "")?.trim().orEmpty(), unidade ?: "ambos")
        }
        componente = c.componenteId?.let { id -> componentes.firstOrNull { it.id == id } ?: RecursoForm(id, "#$id", "", unidade ?: "ambos") }
        local = c.localId?.let { id ->
            locais.firstOrNull { it.id == id }
                ?: RecursoForm(id, c.localTexto?.substringBefore(" — ")?.trim() ?: "#$id", c.localTexto?.substringAfter(" — ", "")?.trim().orEmpty(), unidade ?: "ambos")
        }
        centroCusto = c.centroCusto
        ccEscolhidoAMao = c.centroCusto != null
        titulo = c.titulo
        tipo = c.tipo
        prioridade = c.prioridade
        maquinaParada = c.maquinaParada
        riscoIntegridade = c.riscoIntegridade
        descricao = c.descricao
        prazoDaSs = c.prazoEntrega
        prazoEntrega = c.prazoEntrega?.takeIf { temPrazo }
    }

    /** Prazo escolhido antes de hoje (só vale o que a SS já tinha), a mesma regra do portal. */
    val prazoNoPassado: Boolean
        get() {
            val p = prazoEntrega ?: return false
            val hoje = form.hoje ?: java.time.LocalDate.now().toString()
            return p < hoje && p != prazoDaSs
        }

    /** Escolhe o prazo de entrega (null = sem prazo). */
    fun escolherPrazo(novo: String?) {
        prazoEntrega = novo?.takeIf { temPrazo }
    }

    /**
     * Máquina de outra unidade/área que a que vai atender (ex.: SS automática do IoT): só AVISO, nunca bloqueia nem tira
     * a máquina — o mesmo texto de SolicitacaoController::avisoMaquina no portal.
     */
    val avisoMaquina: String?
        get() {
            val m = recurso?.takeIf { tipoRecurso == TipoRecurso.MAQUINA } ?: return null
            val a = area ?: return null
            val foraDaUnidade = unidade != null && m.unidade != unidade && m.unidade != "ambos"
            val foraDaArea = a.unidade != "ambos" && m.unidade != "ambos" && a.unidade != m.unidade
            if (!foraDaUnidade && !foraDaArea) return null
            val nome = form.unidades.firstOrNull { it.valor == m.unidade }?.rotulo ?: NOMES_UNIDADES[m.unidade] ?: m.unidade
            return "A máquina é da unidade $nome; a SS será atendida por ${a.nome}."
        }

    /** Campo → mensagem do que falta (as mesmas exigências do portal). */
    fun faltas(): Map<String, String> = buildMap {
        if (unidade == null) put("unidade", "Escolha a unidade.")
        if (unidade != null && area == null) put("area", if (areas.isEmpty()) "Nenhuma área executante nesta unidade." else "Escolha a área executante.")
        if (solicitante == null) {
            put("solicitante", if (podeSerEuMesmo) "Escolha o solicitante." else "Você não é solicitante desta unidade: escolha em nome de quem abrir.")
        }
        if (unidade != null && tipoRecurso == null && tiposRecurso.isNotEmpty()) put("tipo_recurso", "Escolha para o que é o chamado.")
        if (precisaEscolha(tipoRecurso) && recurso == null) put("recurso", "Escolha: ${tipoRecurso!!.rotulo.lowercase()}.")
        // Portal novo: em "Máquina / Componentes da máquina" é preciso a máquina OU o componente (sem eles = "Serviço geral").
        if (form.chamadoPara != null && tipoRecurso == TipoRecurso.MAQUINA && recurso == null && componente == null) {
            put("recurso", "Escolha a máquina ou o componente (sem eles, use \"Serviço geral\").")
        }
        if (ccEfetivo.isNullOrBlank()) put("centro_custo", "Escolha o centro de custo.")
        if (titulo.isBlank()) put("titulo", "Escreva um título resumido.")
        if (descricao.isBlank()) put("descricao", "Descreva o problema ou o serviço.")
        if (temPrazo && prazoNoPassado) put("prazo_entrega", "O prazo para entrega não pode ser uma data que já passou.")
        if (bytesAnexos > form.maxBytesAnexos) put("anexos", "Os anexos passam de ${tamanhoLegivel(form.maxBytesAnexos)}: tire algum.")
    }

    /** Campos enviados ao portal (multipart), nos nomes do formulário do portal. */
    fun campos(): Map<String, String> = buildMap {
        put("unidade", unidade.orEmpty())
        put("area_executante_id", area?.id?.toString().orEmpty())
        solicitante?.let { put("solicitante_id", it.id.toString()) }
        tipoRecurso?.let { t -> if (form.chamadoPara != null) put("recurso", t.chave) }
        recurso?.let { r -> campoDoRecurso()?.let { put(it, r.id.toString()) } }
        // Sempre enviado (vazio = sem componente): na revisão, tirar o componente também vale.
        put("componente_id", componente?.takeIf { tipoRecurso == TipoRecurso.MAQUINA }?.id?.toString().orEmpty())
        // Sempre enviado (vazio = sem local específico): na revisão, tirar o local também vale.
        put("local_id", local?.id?.toString().orEmpty())
        ccEfetivo?.let { put("centro_custo", it) }
        put("titulo", titulo.trim())
        put("tipo", tipo)
        put("prioridade", prioridade)
        put("maquina_parada", if (maquinaParada) "1" else "0")
        put("risco_integridade", if (riscoIntegridade && !semRisco) "1" else "0")
        put("descricao", descricao.trim())
        // Prazo de entrega (Ferramentaria; vazio = sem prazo). Nas outras unidades o portal não grava.
        if (temPrazo) put("prazo_entrega", prazoEntrega.orEmpty())
    }

    /**
     * Campo do recurso escolhido: ferramenta/molde do portal = `ferramenta_molde_id` (0.32.0+), a SH4 da SS antiga =
     * `ferramenta_id`; os outros, o do [TipoRecurso].
     */
    private fun campoDoRecurso(): String? = when {
        tipoRecurso == TipoRecurso.FERRAMENTA && form.usaMolde && !recursoSh4 -> "ferramenta_molde_id"
        else -> tipoRecurso?.campo?.takeIf { it.isNotEmpty() }
    }
}
