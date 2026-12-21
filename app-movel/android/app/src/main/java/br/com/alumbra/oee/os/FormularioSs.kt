package br.com.alumbra.oee.os

import org.json.JSONObject

/**
 * Formulário de abertura da SS, como a API do portal devolve (GET /api/app/os/formulario) — o MESMO formulário do
 * portal: unidades em que o usuário é Solicitante, áreas executantes, máquinas e os recursos no lugar da máquina
 * (ferramenta/molde, ativo não produtivo, item de TI; cada um só nas unidades de [recursos]), centros de custo,
 * tipos, prioridades, sugestões de título, solicitante padrão e limites dos anexos.
 */
data class FormularioSs(
    val podeSolicitar: Boolean,
    val unidades: List<Opcao>,
    val areas: List<AreaForm>,
    val maquinas: List<RecursoForm>,
    val ferramentas: List<RecursoForm> = emptyList(),
    val ativos: List<RecursoForm> = emptyList(),
    val itensTi: List<RecursoForm> = emptyList(),
    /** Componentes ("submáquinas", 0.20.0): todos os ativos da unidade; detalhe = onde está hoje. Só com o recurso máquina. */
    val componentes: List<RecursoForm> = emptyList(),
    /** Locais (salas, banheiros…, 0.21.0): todas as unidades, sozinho ou junto do recurso; detalhe = tipo · edificação. */
    val locais: List<RecursoForm> = emptyList(),
    /** Tipo de recurso → unidades que o aceitam (ferramenta, ativo, item_ti). A máquina vale em todas. */
    val recursos: Map<String, List<String>> = emptyMap(),
    val tipos: List<Opcao>,
    val prioridades: List<Opcao>,
    val sugestoes: List<String> = emptyList(),
    /** 0.25.0+: sugestões com unidade, máquina e local (o app filtra como o portal; ver [sugestoesPara]). */
    val sugestoesDetalhe: List<SugestaoTitulo>? = null,
    /** Centros de custo para escolher (valor = código, rótulo = "código — descrição"). */
    val centrosCusto: List<Opcao> = emptyList(),
    val centroCustoUsuario: String? = null,
    val solicitante: PessoaApp? = null,
    /**
     * 0.26.0+: unidades em que quem está logado pode trocar o solicitante (cadastro de mantenedor ativo nelas). null =
     * portal antigo, que não manda a lista (vale a regra antiga: troca em todas).
     */
    val unidadesTrocarSolicitante: List<String>? = null,
    /**
     * 0.30.0+: unidades em que quem está logado pode ser ele mesmo o solicitante (é Solicitante delas). Nas outras
     * (mantenedor ativo que não é Solicitante) a escolha de outro solicitante é obrigatória. null = portal antigo: todas.
     */
    val unidadesEuMesmo: List<String>? = null,
    val maxAnexos: Int = 8,
    val maxBytesAnexos: Long = 20L * 1024 * 1024,
    /** 0.27.0+: "O chamado é para:" do portal (RecursosChamado). null = portal antigo (vale [recursos]). */
    val chamadoPara: ChamadoPara? = null,
    /**
     * 0.32.0+: ferramentas/moldes do portal (Ferramentaria › Ferramentas / moldes) — o "Ferramenta / molde" da SS da
     * Ferramentaria, enviado em `ferramenta_molde_id`. null = portal antigo (vale a lista [ferramentas], `ferramenta_id`).
     */
    val ferramentasMolde: List<RecursoForm>? = null,
    /** 0.32.0+: tipos de cada unidade (Ferramentaria = Corretiva, Troca de formação, Andamento). null = portal antigo ([tipos]). */
    val tiposPorUnidade: Map<String, List<Opcao>>? = null,
    /** 0.32.0+: unidades com o passo "Qual o prazo para entrega?" (opcional, nunca no passado). */
    val unidadesPrazo: List<String> = emptyList(),
    /** Hoje (AAAA-MM-DD, no horário local do portal): o prazo não pode ser antes. */
    val hoje: String? = null,
    /** 0.32.0+: unidades sem o campo Local (Ferramentaria). */
    val unidadesSemLocal: List<String> = emptyList(),
) {
    /** Tipos da unidade — a regra do portal (SolicitacaoServico::tiposDaUnidade); sem unidade ou portal antigo: [tipos]. */
    fun tiposDa(unidade: String?): List<Opcao> = unidade?.let { tiposPorUnidade?.get(it) }?.takeIf { it.isNotEmpty() } ?: tipos

    /** A unidade tem o passo "Qual o prazo para entrega?" (Ferramentaria). */
    fun temPrazo(unidade: String?): Boolean = unidade != null && unidade in unidadesPrazo

    /** A unidade não tem o campo Local (Ferramentaria). */
    fun semLocal(unidade: String?): Boolean = unidade != null && unidade in unidadesSemLocal

    /** Ferramenta/molde do portal (`ferramenta_molde_id`) no lugar da SH4 (`ferramenta_id`, que só fica nas SS antigas). */
    val usaMolde: Boolean get() = ferramentasMolde != null

    /**
     * Opções de "O chamado é para:" na unidade — a MESMA regra do portal (RecursosChamado::daUnidade): cada unidade com as
     * suas (Tecnologia sem máquina; "Serviço geral" em todas). Portal antigo: a máquina sempre e os outros por [recursos].
     */
    fun tiposDeRecurso(unidade: String?): List<TipoRecurso> {
        if (unidade == null) return if (chamadoPara != null) emptyList() else listOf(TipoRecurso.MAQUINA)
        val cp = chamadoPara ?: return TipoRecurso.entries.filter {
            it == TipoRecurso.MAQUINA || unidade in recursos[it.chave].orEmpty()
        }
        return (cp.porUnidade[unidade] ?: listOf("maquina", "geral")).mapNotNull { c -> TipoRecurso.entries.firstOrNull { it.chave == c } }
    }

    /** Opção já escolhida na unidade (Tecnologia = item de TI); null = começa vazia (escolha obrigatória). */
    fun recursoPadrao(unidade: String?): TipoRecurso? = when {
        unidade == null -> null
        chamadoPara == null -> TipoRecurso.MAQUINA
        else -> chamadoPara.padrao[unidade]?.let { c -> TipoRecurso.entries.firstOrNull { it.chave == c } }
    }

    /** "Oferece risco à integridade" escondido (e Não) nesta unidade. */
    fun semRisco(unidade: String?): Boolean = unidade != null && chamadoPara?.semRisco?.contains(unidade) == true

    fun componentesDa(unidade: String?): List<RecursoForm> = componentes.filter { unidade != null && (it.unidade == unidade || it.unidade == "ambos") }

    /**
     * Sugestões do título — a MESMA regra do portal (SugestaoDescricao::escolher): sem unidade, nenhuma; com unidade,
     * primeiro as da máquina e do local escolhidos e depois as gerais da unidade (ou de "Todas"), sem repetir texto.
     * Portal antigo (sem o detalhe): a lista de sempre.
     */
    fun sugestoesPara(unidade: String?, maquinaId: Int?, localId: Int?): List<String> {
        val todas = sugestoesDetalhe ?: return if (unidade == null) emptyList() else sugestoes
        if (unidade == null) return emptyList()
        val daEscolha = todas.filter { (maquinaId != null && it.maquinaId == maquinaId) || (localId != null && it.localId == localId) }
        val gerais = todas.filter { it.maquinaId == null && it.localId == null && (it.unidade == unidade || it.unidade == "ambos") }
        return (daEscolha + gerais).map { it.texto }.distinctBy { it.trim().lowercase() }
    }

    fun locaisDa(unidade: String?): List<RecursoForm> = if (semLocal(unidade)) emptyList() else locais.filter { unidade != null && (it.unidade == unidade || it.unidade == "ambos") }

    fun areasDa(unidade: String?): List<AreaForm> = areas.filter { unidade != null && (it.unidade == unidade || it.unidade == "ambos") }

    fun itensDe(tipo: TipoRecurso, unidade: String?): List<RecursoForm> = when (tipo) {
        TipoRecurso.MAQUINA -> maquinas
        TipoRecurso.FERRAMENTA -> ferramentasMolde ?: ferramentas
        TipoRecurso.ATIVO -> ativos
        TipoRecurso.ITEM_TI -> itensTi
        TipoRecurso.GERAL -> emptyList()
    }.filter { it.fixa || (unidade != null && (it.unidade == unidade || it.unidade == "ambos")) }
}

/** O que o chamado atende, no lugar da máquina (o campo enviado ao portal em [campo]). */
enum class TipoRecurso(val chave: String, val rotulo: String, val campo: String) {
    MAQUINA("maquina", "Máquina / Componentes da máquina", "maquina_id"),
    ATIVO("ativo", "Ativo / Equipamento na fábrica (não produtivo)", "ativo_manutencao_id"),
    FERRAMENTA("ferramenta", "Ferramenta / molde", "ferramenta_id"),
    ITEM_TI("item_ti", "Item do inventário de TI", "item_ti_id"),
    /** Serviço geral: só local + centro de custo (sem campo próprio). */
    GERAL("geral", "Serviço geral", ""),
}

/** "O chamado é para:" do portal: opções de cada unidade, padrão e unidades sem "risco à integridade". */
data class ChamadoPara(
    val porUnidade: Map<String, List<String>>,
    val padrao: Map<String, String>,
    val semRisco: List<String>,
)

data class AreaForm(val id: Int, val nome: String, val unidade: String)

/** Máquina, ferramenta/molde, ativo ou item de TI: código, descrição, detalhe (tipo · local), unidade e centro de custo. */
/** Sugestão de título com o que a tela usa para filtrar (máquina e local: só quando escolhidos). */
data class SugestaoTitulo(val texto: String, val unidade: String, val maquinaId: Int?, val localId: Int?)

data class RecursoForm(
    val id: Int,
    val codigo: String,
    val nome: String,
    val unidade: String,
    val centroCusto: String? = null,
    val detalhe: String? = null,
    /** A máquina que a SS já tem (avaliação): fica na lista mesmo de outra unidade. */
    val fixa: Boolean = false,
    /** Termos a mais para a busca (item de TI: patrimônio, descrição, responsável). */
    val busca: String? = null,
)

/** Pessoa (solicitante): o app busca a foto em os/usuarios/{id}/foto quando [foto] = true. */
data class PessoaApp(
    val id: Int,
    val nome: String,
    val setor: String? = null,
    val centroCusto: String? = null,
    val foto: Boolean = false,
    val iniciais: String = nome.split(" ").filter { it.isNotBlank() }.let { p -> ((p.firstOrNull()?.take(1) ?: "") + (if (p.size > 1) p.last().take(1) else "")).uppercase() },
)

fun pessoaDe(j: JSONObject) = PessoaApp(
    j.optInt("id"), j.optString("nome"), j.texto("setor"), j.texto("centro_custo"), j.optBoolean("foto"),
    j.texto("iniciais") ?: PessoaApp(0, j.optString("nome")).iniciais,
)

fun formularioDe(j: JSONObject): FormularioSs {
    fun opcoes(nome: String) = j.optJSONArray(nome).lista { Opcao(it.optString("valor"), it.optString("rotulo")) }
    fun recurso(r: JSONObject, nome: String, detalhe: String? = null) = RecursoForm(
        r.optInt("id"), r.optString("codigo"), r.optString(nome), r.optString("unidade", "ambos"), r.texto("centro_custo"), detalhe,
    )
    val recursos = j.optJSONObject("recursos")
    return FormularioSs(
        podeSolicitar = j.optBoolean("pode_solicitar"),
        unidades = opcoes("unidades"),
        areas = j.optJSONArray("areas").lista { AreaForm(it.optInt("id"), it.optString("nome"), it.optString("unidade", "ambos")) },
        maquinas = j.optJSONArray("maquinas").lista { recurso(it, "nome").copy(fixa = it.optBoolean("fixa")) },
        ferramentas = j.optJSONArray("ferramentas").lista { recurso(it, "descricao") },
        ativos = j.optJSONArray("ativos").lista { a ->
            recurso(a, "descricao", listOfNotNull(a.texto("tipo"), a.texto("local")).joinToString(" · ").ifBlank { null })
        },
        componentes = j.optJSONArray("componentes").lista { c -> recurso(c, "descricao", c.texto("onde")) },
        locais = j.optJSONArray("locais").lista { l ->
            recurso(l, "nome", listOfNotNull(l.texto("tipo"), l.texto("edificacao")).joinToString(" · ").ifBlank { null })
        },
        // 0.27.0+: "rotulo" = Tipo + Modelo + "de <responsável>" (+ "(está com você)"), "busca" = patrimônio, descrição…
        itensTi = j.optJSONArray("itens_ti").lista { i ->
            val rot = i.texto("rotulo")
            if (rot != null) recurso(i, "descricao").copy(nome = rot, busca = i.texto("busca"))
            else recurso(i, "descricao", if (i.optBoolean("comigo")) "Está com você" else null)
        },
        recursos = recursos?.keys()?.asSequence()?.associateWith { k ->
            recursos.optJSONArray(k)?.let { a -> List(a.length()) { a.getString(it) } }.orEmpty()
        }.orEmpty(),
        tipos = opcoes("tipos"),
        prioridades = opcoes("prioridades"),
        sugestoes = j.optJSONArray("sugestoes")?.let { a -> List(a.length()) { a.getString(it) } }.orEmpty(),
        sugestoesDetalhe = j.optJSONArray("sugestoes_detalhe")?.lista {
            SugestaoTitulo(it.optString("texto"), it.optString("unidade"), it.optInt("maquina_id").takeIf { id -> id > 0 },
                it.optInt("local_id").takeIf { id -> id > 0 })
        },
        centrosCusto = j.optJSONArray("centros_custo").lista { Opcao(it.optString("codigo"), "${it.optString("codigo")} — ${it.optString("descricao")}") },
        centroCustoUsuario = j.texto("centro_custo_usuario"),
        solicitante = j.optJSONObject("solicitante")?.let(::pessoaDe),
        unidadesTrocarSolicitante = j.optJSONArray("unidades_trocar_solicitante")?.let { a -> List(a.length()) { a.getString(it) } },
        unidadesEuMesmo = j.optJSONArray("unidades_eu_mesmo")?.let { a -> List(a.length()) { a.getString(it) } },
        chamadoPara = j.optJSONObject("chamado_para")?.let { c ->
            val pu = c.optJSONObject("por_unidade")
            val pd = c.optJSONObject("padrao")
            ChamadoPara(
                porUnidade = pu?.keys()?.asSequence()?.associateWith { k -> pu.optJSONArray(k)?.let { a -> List(a.length()) { a.getString(it) } }.orEmpty() }.orEmpty(),
                padrao = pd?.keys()?.asSequence()?.associateWith { k -> pd.optString(k) }.orEmpty(),
                semRisco = c.optJSONArray("sem_risco")?.let { a -> List(a.length()) { a.getString(it) } }.orEmpty(),
            )
        },
        ferramentasMolde = j.optJSONArray("ferramentas_molde")?.lista { recurso(it, "descricao") },
        tiposPorUnidade = j.optJSONObject("tipos_por_unidade")?.let { t ->
            t.keys().asSequence().associateWith { k -> t.optJSONArray(k).lista { Opcao(it.optString("valor"), it.optString("rotulo")) } }
        },
        unidadesPrazo = j.optJSONObject("prazo_entrega")?.optJSONArray("unidades")?.let { a -> List(a.length()) { a.getString(it) } }.orEmpty(),
        hoje = j.optJSONObject("prazo_entrega")?.texto("hoje"),
        unidadesSemLocal = j.optJSONArray("sem_local")?.let { a -> List(a.length()) { a.getString(it) } }.orEmpty(),
        maxAnexos = j.optJSONObject("anexos")?.optInt("max_arquivos", 8) ?: 8,
        maxBytesAnexos = j.optJSONObject("anexos")?.optLong("max_bytes_total", 20L * 1024 * 1024) ?: (20L * 1024 * 1024),
    )
}

/** Foto ou vídeo pronto para enviar (já compactado no celular). */
data class AnexoSs(
    val arquivo: java.io.File,
    val nome: String,
    val mime: String,
    val video: Boolean,
) {
    val tamanho: Long get() = arquivo.length()
}

/** "1,5 MB" / "320 KB". */
fun tamanhoLegivel(bytes: Long): String =
    if (bytes >= 1_048_576) "%.1f MB".format(java.util.Locale("pt", "BR"), bytes / 1_048_576.0) else "${maxOf(1, bytes / 1024)} KB"
