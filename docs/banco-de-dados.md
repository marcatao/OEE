# Banco de dados — OEE Alumbra

> Gerado por `php artisan banco:documentar` a partir das migrações (tipos do **SQL Server**). Não edite as
> seções geradas: mude a migração e gere de novo. O trecho "Decisões e sugestões de modelagem" é mantido.

- **205** tabelas do sistema e **6** de infraestrutura do Laravel.
- Origem: **Sistema OEE** (criada e mantida pelo portal), **Protheus** (copiada pela sincronização, só leitura no Protheus) ou
  **Mista** (parte dos campos vem do Protheus na primeira sincronização e o resto é do portal).
- Todas as datas são gravadas em UTC. Cadastros têm auditoria (`criado_em`, `criado_por_id`, `atualizado_em`, `atualizado_por_id` → `usuarios`).

## Diagrama

Tabelas de infraestrutura e as ligações de auditoria (`criado_por_id`/`atualizado_por_id` → `usuarios`) ficam fora do
diagrama para ele ficar legível. Linha tracejada = ligação por código, sem chave estrangeira no banco.

```mermaid
erDiagram
    PORT001 {
        int ID PK
        varchar(50) RG
        varchar(50) NOME
        int ID_EMPRESA
        varchar(max) FOTO
        varchar(50) TELEFONE
        varchar(50) EMAIL
        int RESP
        datetime DT_ULT_ATUIALIZAO
    }
    PORT002 {
        int ID
        varchar(50) NOME PK
        int RESP
        datetime DT_ULT_ALT
    }
    PORT003 {
        int ID PK
        int ID_VISITANTE
        int ID_EMPRESA
        int ID_RESPONSAVEL
        datetime DT_IN
        datetime DT_OUT
        int STATUS
        int RESPONSAVEL
        datetime DT_ULT_ALTERACAO
        varchar(50) MOTIVO
    }
    PORT004 {
        int ID PK
        varchar(50) NOME
        varchar(50) PLACA
        int STATUS
        int RESPONSAVEL
        datetime DT_ULT_ALT
        varchar(max) FOTO
    }
    PORT005 {
        int ID PK
        int ID_VEICULO
        int ID_FUNCIONARIO
        datetime DT_OUT
        datetime DT_IN
        int STATUS
        int RESPONSAVEL
        datetime DT_ULT_ALTERACAO
    }
    PORT006 {
        int ID PK
        int ID_FUNC
        varchar(50) VEICULO_IN
        varchar(50) PLACA_IN
        datetime DT_IN
        varchar(50) VEICULO_OUT
        varchar(50) PLACA_OUT
        datetime DT_OUT
        int RESPONSAVEL
        datetime DT_ULT_ALT
        int STATUS
    }
    PORT007 {
        int ID PK
        datetime DATA_IN
        int USER_IN
        datetime DATA_OUT
        int USER_ALT
        varchar(50) RG_MOTO
        varchar(50) NOME_MOTORISTA
        varchar(50) VEICULO
        varchar(50) PLACA_VEICULO
        varchar(50) FORNECEDOR
        varchar(50) RESPONSAVEL
        numeric(10,0) NR_NF
        varchar(150) CHAVE_NFE
        nchar(10) MATERIAL_DEVOLVIDO
        int STATUS
        nvarchar(50) CNPJ
        int CD_FORNECEDOR
    }
    REP001 {
        int ID_POST PK
        int AUTOR
        nvarchar(max) MENSAGEM
        int TAG
        nvarchar(max) ID_GRUPO
        int STATUS
        datetime DT_POST
        datetime DT_DESTAQUE
    }
    REP001_ {
        int ID_POST
        int ID_GRUPO
    }
    REP002 {
        int ID_TAG PK
        nvarchar(255) NOME_TAG
        int DN_USUARIO
    }
    REP003 {
        int ID_CURTIDA PK
        int ID_POST
        int ID_FUNC
        datetime DT_CURTIU
    }
    REP004 {
        int ID_COMENTARIO PK
        int ID_POST
        int ID_FUNC
        nvarchar(max) DN_COMENTARIO
        datetime DT_COMENTARIO
    }
    REP005 {
        int ID_VISUALIZACAO PK
        int ID_POST
        int ID_FUNC
        datetime DT_VISUALIZACAO
    }
    acessos_auditoria_eventos {
        bigint id PK
        bigint usuario_id FK
        datetime data_hora
        nvarchar(30) acao
        nvarchar(500) detalhe
        nvarchar(45) ip
    }
    acessos_paginas {
        bigint id PK
        bigint usuario_id FK
        datetime data_hora
        nvarchar(120) rota
        nvarchar(300) caminho
        nvarchar(45) ip
    }
    acessos_revisoes {
        bigint id PK
        bigint usuario_id FK
        datetime revisado_em
        bigint revisado_por_id FK
        nvarchar(20) resultado
        nvarchar(500) observacao
        nvarchar(64) impressao
        nvarchar(max) concessoes
    }
    agendas_sincronizacao {
        bigint id PK
        nvarchar(40) chave UK
        bit ativo
        int intervalo_minutos
        nchar(5) inicio
        datetime ultimo_horario
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    apontamentos {
        bigint id PK
        bigint maquina_id FK
        bigint turno_id FK
        bigint produto_id FK
        datetime inicio
        datetime fim
        float(53) ciclo_ideal_s
        int total_produzido
        int pecas_boas
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    apontamentos_estado {
        bigint id PK
        bigint maquina_id FK
        bigint legenda_id FK
        datetime inicio
        datetime fim
        nvarchar(40) referencia
        nvarchar(500) observacao
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        bigint ordem_producao_id FK
        smallint ciclo_medio
        bigint iot_dispositivo_id FK
        nvarchar(20) iot_canal
        bigint solicitacao_vinculada_id FK
        int ciclos
        smallint cavidades
        int pecas
        int ciclo_medio_ms
        bigint operador_responsavel_id FK
    }
    assistente_conversas {
        bigint id PK
        bigint usuario_id FK
        nvarchar(120) titulo
        nvarchar(max) mensagens
        datetime criado_em
        datetime atualizado_em
    }
    assistente_perguntas {
        bigint id PK
        bigint conversa_id FK
        bigint usuario_id FK
        nvarchar(2000) pergunta
        int posicao
        nvarchar(12) situacao
        smallint etapas
        nvarchar(1000) ferramentas
        nvarchar(60) modelo
        int tokens_entrada
        int tokens_saida
        int tokens_cache_leitura
        int tokens_cache_escrita
        nvarchar(1000) erro
        datetime criado_em
        datetime concluida_em
    }
    biblioteca_autores {
        bigint id PK
        nvarchar(200) nome
        bit ativo
        int intranet_id
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    biblioteca_categorias {
        bigint id PK
        nvarchar(200) nome
        bit ativo
        int intranet_id
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    biblioteca_configuracao {
        bigint id PK
        bit aviso_atrasos_ativo
        datetime aviso_atrasos_enviado_em
        nvarchar(500) aviso_atrasos_resultado
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    biblioteca_doadores {
        bigint id PK
        nvarchar(200) nome
        bit ativo
        int intranet_id
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    biblioteca_editoras {
        bigint id PK
        nvarchar(200) nome
        bit ativo
        int intranet_id
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    biblioteca_emprestimos {
        bigint id PK
        bigint livro_id FK
        bigint usuario_id FK
        int intranet_cd_func
        int intranet_id
        datetime saida_em
        date devolucao_prevista
        tinyint prorrogacoes
        datetime devolvido_em
        int dias_atraso
        int dias_abonados
        decimal(8, multa
        nvarchar(500) observacao
        nvarchar(500) observacao_devolucao
        nvarchar(120) bibliotecaria
        bigint emprestado_por_id FK
        bigint devolvido_por_id FK
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    biblioteca_livros {
        bigint id PK
        int codigo UK
        nvarchar(300) titulo
        nvarchar(300) subtitulo
        bigint autor_id FK
        bigint editora_id FK
        bigint categoria_id FK
        bigint localizacao_id FK
        bigint doador_id FK
        nvarchar(20) isbn
        smallint ano
        smallint paginas
        nvarchar(max) sinopse
        nvarchar(300) capa
        nvarchar(20) capa_origem
        datetime capa_buscada_em
        bit ativo
        nvarchar(200) motivo_indisponivel
        nvarchar(50) situacao_intranet
        nvarchar(20) origem
        bigint id_post
        datetime cadastrado_em
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    biblioteca_localizacoes {
        bigint id PK
        nvarchar(200) nome
        bit ativo
        int intranet_id
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    biblioteca_reservas {
        bigint id PK
        bigint livro_id FK
        bigint usuario_id FK
        nvarchar(20) situacao
        nvarchar(300) observacao
        datetime atendida_em
        bigint emprestimo_id FK
        datetime cancelada_em
        bigint cancelada_por_id FK
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    calendario_dias {
        bigint id PK
        bigint calendario_id FK
        date data
        nvarchar(12) tipo
        nvarchar(120) descricao
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    calendarios {
        bigint id PK
        nvarchar(20) unidade
        nvarchar(80) nome
        smallint ano
        nvarchar(300) descricao
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        nvarchar(7) dias_semana
    }
    cardapio_opcoes_light {
        bigint id PK
        nvarchar(100) nome
        bit ativo
        int ordem
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        nvarchar(20) dias_semana
        datetime excluido_em
        bigint excluido_por_id FK
        bit premium
        nvarchar(5) hora_limite
    }
    cardapio_pedidos_light {
        bigint id PK
        date dia
        bigint usuario_id FK
        bigint opcao_id FK
        nvarchar(200) observacao
        datetime cancelado_em
        datetime criado_em
        datetime atualizado_em
        nvarchar(5) hora_refeicao
    }
    cardapios {
        bigint id PK
        date semana_inicio
        date semana_fim
        nvarchar(300) arquivo
        nvarchar(50) tipo
        int tamanho
        nvarchar(200) nome_original
        nvarchar(500) observacao
        bigint id_post
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    centros_custo {
        bigint id PK
        nchar(8) ctt_filial
        nvarchar(20) ctt_custo
        nvarchar(40) ctt_desc01
        nchar(1) ctt_classe
        nchar(1) ctt_bloq
        nvarchar(20) ctt_ccsup
        nchar(8) ctt_dtexis
        nchar(8) ctt_dtexsf
        nchar(1) d_e_l_e_t_
        int r_e_c_n_o_
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        nvarchar(20) unidade
    }
    clientes {
        bigint id PK
        nvarchar(8) a1_filial
        nvarchar(10) a1_cod
        nvarchar(4) a1_loja
        nvarchar(60) a1_nome
        nvarchar(40) a1_nreduz
        nchar(1) a1_pessoa
        nchar(1) a1_tipo
        nvarchar(20) a1_cgc
        nvarchar(20) a1_inscr
        nvarchar(80) a1_end
        nvarchar(40) a1_bairro
        nvarchar(60) a1_mun
        nchar(2) a1_est
        nvarchar(10) a1_cep
        nvarchar(5) a1_ddd
        nvarchar(30) a1_tel
        nvarchar(255) a1_email
        nvarchar(10) a1_vend
        nchar(1) a1_msblql
        int r_e_c_n_o_ UK
        datetime sincronizado_em
    }
    compras_apelidos {
        bigint id PK
        nvarchar(10) fornecedor_cod
        nvarchar(4) fornecedor_loja
        nvarchar(30) produto
        nvarchar(80) apelido
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    compras_aprovadores {
        bigint id PK
        nvarchar(10) aprovador_cod UK
        bigint usuario_id FK
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    compras_pedido_tags {
        bigint id PK
        nvarchar(8) c7_filial
        nvarchar(10) c7_num
        nvarchar(40) tag
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        datetime removido_em
        bigint removido_por_id FK
    }
    consumos_materiais {
        bigint id PK
        nvarchar(20) unidade
        bigint maquina_id FK
        bigint ordem_producao_id FK
        tinyint turno
        datetime apontado_em
        date dia
        nvarchar(12) origem
        nvarchar(500) observacao
        datetime excluido_em
        bigint excluido_por_id FK
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        nvarchar(12) status_protheus
        datetime aprovado_em
        bigint aprovado_por_id FK
        datetime enviado_protheus_em
    }
    consumos_materiais_itens {
        bigint id PK
        bigint consumo_material_id FK
        nvarchar(30) produto
        nvarchar(120) descricao
        nvarchar(2) um
        decimal(18, consumo_material
        decimal(18, consumo_master
        decimal(18, consumo_aditivo
        decimal(18, consumo_moido
        decimal(18, descarte
        decimal(18, moido_gerado
        decimal(18, sobra_final
    }
    controle_apis {
        bigint id PK
        nvarchar(150) chave UK
        bit ativo
        nvarchar(300) motivo
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    controle_apis_historico {
        bigint id PK
        nvarchar(150) chave
        bit ativo
        nvarchar(300) motivo
        datetime data_hora
        bigint usuario_id FK
    }
    dispositivos_iot {
        bigint id PK
        nvarchar(40) codigo UK
        nvarchar(120) nome
        nvarchar(20) tipo
        nvarchar(20) protocolo
        nvarchar(200) endereco
        int porta
        nvarchar(250) topico
        bigint maquina_id FK
        datetime ultimo_sinal_em
        nvarchar(500) observacao
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        nvarchar(20) unidade
    }
    edificacoes {
        bigint id PK
        nvarchar(20) unidade
        bigint planta_id FK
        nvarchar(20) codigo
        nvarchar(120) nome
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    empenhos_op {
        bigint id PK
        nvarchar(8) d4_filial
        nvarchar(30) d4_cod
        nvarchar(20) d4_op
        nvarchar(20) op_numero
        nvarchar(4) d4_local
        nchar(8) d4_data
        float(53) d4_qtdeori
        float(53) d4_quant
        nvarchar(3) d4_trt
        nvarchar(20) d4_lotectl
        nvarchar(20) d4_oporig
        nchar(1) d_e_l_e_t_
        int r_e_c_n_o_ UK
        datetime sincronizado_em
    }
    entra_sincronizacao_agenda {
        bigint id PK
        bit ativo
        nvarchar(20) dias_semana
        nvarchar(100) horarios
        bit usuarios
        bit grupos
        bit espelhar_situacao
        bit refletir_no_entra
        datetime executar_agora_em
        bigint executar_agora_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    entra_sincronizacao_historico {
        bigint id PK
        datetime alterado_em
        bigint alterado_por_id FK
        nvarchar(1000) resumo
        nvarchar(max) antes
        nvarchar(max) depois
    }
    entra_sincronizacao_mudancas {
        bigint id PK
        bigint sincronizacao_id FK
        datetime data_hora
        nvarchar(10) tipo
        bigint usuario_id FK
        bigint grupo_id FK
        nvarchar(30) acao
        nvarchar(20) sentido
        bigint feito_por_id FK
        nvarchar(500) detalhe
    }
    entra_sincronizacoes {
        bigint id PK
        nvarchar(20) origem
        bigint solicitado_por_id FK
        datetime iniciado_em
        datetime terminado_em
        nvarchar(20) situacao
        nvarchar(max) resumo
        nvarchar(1000) mensagem
    }
    erros_apis {
        bigint id PK
        datetime data_hora
        nvarchar(20) api
        nvarchar(150) rota
        nvarchar(7) metodo
        nvarchar(300) caminho
        smallint status
        int duracao_ms
        bigint usuario_id FK
        nvarchar(45) ip
        nvarchar(300) mensagem
    }
    estoque_movimentacoes {
        bigint id PK
        bigint produto_id FK
        nvarchar(20) tipo
        int quantidade
        int saldo
        decimal(14, valor_unitario
        bigint ordem_servico_id FK
        nvarchar(500) observacao
        bigint usuario_id FK
        datetime criado_em
    }
    estoque_produtos {
        bigint id PK
        nvarchar(20) unidade
        nvarchar(200) descricao
        nvarchar(100) marca
        int quantidade
        decimal(14, valor_unitario
        nvarchar(20) centro_custo
        nvarchar(500) observacao
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    estruturas_produto {
        bigint id PK
        nvarchar(8) g1_filial
        nvarchar(30) g1_cod
        nvarchar(30) g1_comp
        nvarchar(3) g1_trt
        float(53) g1_quant
        float(53) g1_perda
        nchar(8) g1_ini
        nchar(8) g1_fim
        nchar(1) g1_fixvar
        nvarchar(3) g1_revini
        nvarchar(3) g1_revfim
        nchar(1) d_e_l_e_t_
        int r_e_c_n_o_
        datetime sincronizado_em
    }
    faltas_produto {
        bigint id PK
        nvarchar(6) zb5_filial
        nvarchar(10) zb5_doc
        nvarchar(16) zb5_produt
        float(53) zb5_qtdsol
        float(53) zb5_qtdate
        nvarchar(6) zb5_pedido
        float(53) zb5_vlped
        nvarchar(19) zb5_solici
        nchar(8) zb5_dtsoli
        nvarchar(8) zb5_horini
        nchar(8) zb5_dtaten
        nvarchar(8) zb5_horfim
        nvarchar(19) zb5_atendi
        nchar(1) zb5_status
        datetime solicitado_em
        datetime atendido_em
        nchar(1) d_e_l_e_t_
        int r_e_c_n_o_ UK
        datetime sincronizado_em
        nvarchar(10) c5_cliente
        nvarchar(4) c5_lojacli
    }
    ferr_componente_etapas {
        bigint id PK
        bigint ferr_componente_id FK
        bigint etapa_id FK
        smallint ordem
        datetime concluida_em
        bigint concluida_por_id FK
    }
    ferr_componentes {
        bigint id PK
        bigint solicitacao_id FK
        bigint ordem_servico_id FK
        bigint ordem_componente_id FK
        bigint componente_id FK
        int quantidade
        smallint prioridade
        nvarchar(255) imagem_caminho
        nvarchar(150) imagem_nome
        nvarchar(80) imagem_mime
        nvarchar(12) estado
        bigint etapa_atual_id FK
        datetime concluido_em
        datetime excluido_em
        bigint excluido_por_id FK
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    ferr_etapas {
        bigint id PK
        nvarchar(20) unidade
        smallint ordem
        nvarchar(60) nome
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    ferr_ferramentas {
        bigint id PK
        nvarchar(20) unidade
        nvarchar(30) codigo UK
        nvarchar(150) descricao
        nvarchar(500) observacao
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    ferr_lotes {
        bigint id PK
        bigint ferr_componente_id FK
        int quantidade
        bigint etapa_atual_id FK
        nvarchar(12) estado
        nvarchar(400) concluidas
        datetime concluido_em
        datetime encerrado_em
        bigint juntado_no_id
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    ferramentas {
        bigint id PK
        nvarchar(8) h4_filial
        nvarchar(10) h4_codigo
        nvarchar(120) h4_descri
        float(53) h4_quant
        float(53) h4_vidauti
        nchar(1) h4_tipovid
        int h4_qtdcav
        int h4_qtdcavativas
        nvarchar(20) unidade
        nchar(1) d_e_l_e_t_
        int r_e_c_n_o_
        datetime sincronizado_em
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        bit disponivel
    }
    filtros_usuarios {
        bigint id PK
        bigint usuario_id FK
        nvarchar(40) tela
        nvarchar(80) nome
        nvarchar(max) filtros
        bit padrao
        datetime criado_em
        datetime atualizado_em
    }
    fornecedores {
        bigint id PK
        nvarchar(8) a2_filial
        nvarchar(10) a2_cod
        nvarchar(4) a2_loja
        nvarchar(60) a2_nome
        nvarchar(40) a2_nreduz
        nchar(1) a2_tipo
        nvarchar(20) a2_cgc
        nvarchar(20) a2_inscr
        nvarchar(80) a2_end
        nvarchar(40) a2_bairro
        nvarchar(60) a2_mun
        nchar(2) a2_est
        nvarchar(10) a2_cep
        nvarchar(5) a2_ddd
        nvarchar(30) a2_tel
        nvarchar(255) a2_email
        nvarchar(40) a2_contato
        nchar(1) a2_msblql
        datetime s_t_a_m_p_
        datetime i_n_s_d_t_
        int r_e_c_n_o_ UK
        datetime sincronizado_em
    }
    grupo_permissoes {
        bigint grupo_id PK, FK
        nvarchar(60) permissao PK
    }
    grupo_usuario {
        bigint grupo_id PK, FK
        bigint usuario_id PK, FK
    }
    grupos {
        bigint id PK
        nvarchar(80) nome UK
        nvarchar(300) descricao
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        nvarchar(36) entra_id
        datetime entra_sincronizado_em
        nvarchar(max) perfis
        datetime desativado_pelo_entra_em
    }
    grupos_produto {
        bigint id PK
        nvarchar(8) bm_filial
        nvarchar(10) bm_grupo
        nvarchar(60) bm_desc
        int r_e_c_n_o_ UK
        datetime sincronizado_em
    }
    integra_cegonhas {
        bigint id PK
        bigint id_post UK
        nvarchar(80) nome_bebe
        date nascimento
        nvarchar(10) sexo
        bigint usuario_id FK
        nvarchar(20) parentesco
        nvarchar(100) setor
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    integra_comentarios {
        int id_comentario PK
        datetime editado_em
        datetime excluido_em
        bigint excluido_por_id FK
    }
    integra_de_para_grupos {
        bigint id PK
        int id_grupo_intranet UK
        nvarchar(150) nome_intranet
        bigint grupo_id FK
        bit todos
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    integra_eventos {
        bigint id PK
        int id_post
        int id_comentario
        int id_tag
        nvarchar(30) acao
        nvarchar(max) detalhes
        bigint usuario_id FK
        nvarchar(45) ip
        datetime em
    }
    integra_imagens {
        bigint id PK
        int id_post
        nvarchar(255) arquivo UK
        nvarchar(255) nome_original
        nvarchar(100) tipo
        bigint tamanho
        nvarchar(20) origem
        bigint enviado_por_id FK
        datetime enviado_em
    }
    integra_importacoes {
        bigint id PK
        nvarchar(20) situacao
        nvarchar(20) tabela_atual
        nvarchar(max) progresso
        nvarchar(max) mensagem
        bigint usuario_id FK
        datetime iniciado_em
        datetime sinal_em
        datetime concluido_em
    }
    integra_leituras {
        bigint id PK
        bigint usuario_id FK
        int id_post
        datetime comentarios_lidos_em
    }
    integra_postagens {
        int id_post PK
        nvarchar(150) titulo
        datetime publicar_em
        datetime publicado_em
        bigint publicado_por_id FK
        datetime fixado_ate
        bit avisar_email
        datetime editado_em
        bigint editado_por_id FK
        datetime excluido_em
        bigint excluido_por_id FK
        nvarchar(20) origem
    }
    integra_publicos {
        bigint id PK
        int id_post
        bigint grupo_id FK
    }
    integra_tags_desativadas {
        int id_tag PK
        datetime desativada_em
        bigint desativada_por_id FK
    }
    legendas {
        bigint id PK
        nvarchar(12) codigo UK
        nvarchar(120) descricao
        nvarchar(20) tipo
        nvarchar(7) cor
        int ordem
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        nvarchar(20) unidade
        bit exige_op
        nvarchar(20) abre_ss_unidade
        bigint abre_ss_area_executante_id FK
        bit exibir_dashboards
    }
    linhas {
        bigint id PK
        bigint planta_id FK
        nvarchar(20) codigo
        nvarchar(120) nome
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        nvarchar(20) unidade
        bigint edificacao_id FK
    }
    maos_de_obra {
        bigint id PK
        nvarchar(30) b1_cod UK
        decimal(6, fator_servico
        nvarchar(20) unidade
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    maquinas {
        bigint id PK
        bigint linha_id FK
        nvarchar(30) codigo UK
        nvarchar(120) nome
        nvarchar(120) fabricante
        nvarchar(120) modelo
        float(53) ciclo_ideal_s
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        nvarchar(20) centro_custo
        int micro_parada_s
        int macro_parada_s
        nvarchar(100) iot1_id
        nvarchar(100) iot1_canal
        nvarchar(20) iot1_tipo
        nvarchar(100) iot2_id
        nvarchar(100) iot2_canal
        nvarchar(20) iot2_tipo
        nvarchar(100) iot3_id
        nvarchar(100) iot3_canal
        nvarchar(20) iot3_tipo
        nvarchar(8) hb_filial
        int r_e_c_n_o_
        nchar(1) d_e_l_e_t_
        datetime sincronizado_em
        datetime excluida_protheus_em
        bigint iot1_dispositivo_id FK
        bigint iot2_dispositivo_id FK
        bigint iot3_dispositivo_id FK
        nvarchar(20) unidade
        nvarchar(12) situacao
        datetime situacao_desde
        bigint situacao_legenda_id FK
        bigint ordem_producao_id FK
        bigint calendario_id FK
        nvarchar(7) dias_semana
        nvarchar(5) jornada_inicio
        nvarchar(5) jornada_fim
        nvarchar(200) horarios_semana
        int micro_parada_ms
        int macro_parada_ms
        nvarchar(1000) turnos_semana
        bit liberado_ss
    }
    metas_producao {
        bigint id PK
        nvarchar(30) produto
        nvarchar(3) revisao
        nvarchar(30) item_mo
        float(53) horas
        float(53) base
        float(53) por_minuto
        datetime vigente_desde
        datetime registrado_em
        float(53) fator_servico
    }
    metas_producao_horas {
        bigint id PK
        bigint maquina_id FK
        bigint ordem_producao_id FK
        date dia
        datetime hora_inicio
        float(53) meta_por_minuto
        int segundos
        float(53) meta
        int pecas
        datetime atualizado_em
    }
    monitor_apis {
        bigint id PK
        nvarchar(60) codigo UK
        nvarchar(150) nome
        nvarchar(max) descricao
        nvarchar(40) sistema_origem
        nvarchar(20) ambiente
        nvarchar(500) base_url
        nvarchar(20) versao
        nvarchar(20) situacao
        nvarchar(10) criticidade
        bigint responsavel_id FK
        nvarchar(160) responsavel_email
        nvarchar(20) auth_tipo
        nvarchar(60) auth_cabecalho
        nvarchar(max) auth_valor_cifrado
        nvarchar(500) documentacao_url
        nvarchar(500) openapi_url
        bit dados_pessoais
        bit validar_tls
        smallint falhas_para_incidente
        int limite_req_min
        date descontinuacao_em
        datetime cert_expira_em
        datetime cert_verificado_em
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    monitor_apis_alertas {
        bigint id PK
        bigint incidente_id
        bigint api_id
        nvarchar(20) tipo
        nvarchar(200) titulo
        nvarchar(max) texto
        datetime criado_em
        datetime email_enviado_em
        smallint email_tentativas
        nvarchar(300) email_erro
    }
    monitor_apis_chaves {
        bigint id PK
        bigint api_id FK
        bigint consumidor_id FK
        nvarchar(12) tipo
        nvarchar(150) descricao
        nvarchar(16) prefixo UK
        nvarchar(64) hash
        nvarchar(300) escopos
        datetime expira_em
        datetime revogada_em
        bigint revogada_por_id FK
        datetime ultimo_uso_em
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    monitor_apis_consumidores {
        bigint id PK
        nvarchar(150) nome
        nvarchar(20) tipo
        nvarchar(120) contato_nome
        nvarchar(160) contato_email
        nvarchar(max) observacao
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    monitor_apis_endpoints {
        bigint id PK
        bigint api_id FK
        nvarchar(7) metodo
        nvarchar(300) caminho
        nvarchar(200) descricao
        bit monitorar
        smallint status_esperado
        smallint timeout_s
        smallint intervalo_min
        int latencia_alerta_ms
        datetime ultima_verificacao_em
        bit ultimo_ok
        smallint falhas_seguidas
        datetime excluido_em
        bigint excluido_por_id FK
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    monitor_apis_eventos {
        bigint id PK
        bigint usuario_id FK
        nvarchar(30) acao
        nvarchar(40) entidade
        bigint entidade_id
        nvarchar(300) resumo
        nvarchar(max) antes
        nvarchar(max) depois
        nvarchar(45) ip
        datetime data_hora
    }
    monitor_apis_incidentes {
        bigint id PK
        bigint api_id FK
        bigint endpoint_id
        nvarchar(20) tipo
        nvarchar(10) severidade
        nvarchar(300) resumo
        datetime aberto_em
        datetime reconhecido_em
        bigint reconhecido_por_id FK
        datetime fechado_em
        nvarchar(20) fechamento
        bigint fechado_por_id FK
        nvarchar(max) nota
    }
    monitor_apis_requisicoes {
        bigint id PK
        bigint api_id
        bigint chave_id
        datetime ocorrido_em
        nvarchar(7) metodo
        nvarchar(300) caminho
        smallint status
        int latencia_ms
        nvarchar(45) ip
        nvarchar(100) consumidor
    }
    monitor_apis_verificacoes {
        bigint id PK
        bigint endpoint_id
        bigint api_id
        datetime executado_em
        smallint status_http
        int latencia_ms
        bit ok
        nvarchar(400) erro
    }
    motivos_parada {
        bigint id PK
        nvarchar(20) codigo UK
        nvarchar(200) descricao
        nvarchar(60) categoria
        bit planejada
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    movimentos_producao {
        bigint id PK
        nvarchar(8) d3_filial
        nvarchar(3) d3_tm
        nvarchar(3) d3_cf
        nvarchar(30) d3_cod
        nvarchar(2) d3_um
        float(53) d3_quant
        nvarchar(4) d3_local
        nvarchar(20) d3_doc
        nchar(8) d3_emissao
        nvarchar(10) d3_numseq
        float(53) d3_custo1
        nchar(1) d3_estorno
        nvarchar(20) op
        nvarchar(20) op_numero
        nvarchar(20) tipo
        nchar(1) d_e_l_e_t_
        int r_e_c_n_o_ UK
        datetime sincronizado_em
        float(53) custo_medio
    }
    notas_entrada_compra {
        bigint id PK
        nvarchar(8) d1_filial
        nvarchar(12) d1_doc
        nvarchar(3) d1_serie
        nvarchar(10) d1_fornece
        nvarchar(4) d1_loja
        nvarchar(4) d1_item
        nvarchar(30) d1_cod
        nvarchar(10) d1_pedido
        nvarchar(4) d1_itempc
        float(53) d1_quant
        float(53) d1_vunit
        float(53) d1_total
        float(53) d1_valipi
        nchar(8) d1_emissao
        nchar(8) d1_dtdigit
        nvarchar(3) f1_prefixo
        nvarchar(12) f1_dupl
        datetime s_t_a_m_p_
        datetime i_n_s_d_t_
        int r_e_c_n_o_ UK
        datetime sincronizado_em
    }
    notas_fiscais_op {
        bigint id PK
        nvarchar(8) d2_filial
        nvarchar(20) d2_doc
        nvarchar(3) d2_serie
        nvarchar(4) d2_item
        nvarchar(30) d2_cod
        nvarchar(2) d2_um
        float(53) d2_quant
        nvarchar(4) d2_local
        nchar(8) d2_emissao
        float(53) d2_custo1
        nvarchar(5) d2_cf
        nvarchar(10) d2_cliente
        nvarchar(4) d2_loja
        nvarchar(20) op
        nvarchar(20) op_numero
        nchar(1) d_e_l_e_t_
        int r_e_c_n_o_ UK
        datetime sincronizado_em
        float(53) custo_medio
    }
    notificacoes_dispensadas {
        bigint id PK
        bigint usuario_id FK
        nvarchar(190) notificacao_id
        nvarchar(20) motivo
        datetime dispensada_em
    }
    operadores {
        bigint id PK
        nvarchar(20) unidade
        bigint usuario_id FK, UK
        nvarchar(120) nome
        nvarchar(20) matricula
        nvarchar(20) centro_custo
        bigint calendario_id FK
        nvarchar(5) jornada_inicio
        nvarchar(5) jornada_fim
        smallint intervalo_min
        nvarchar(7) dias_semana
        nvarchar(200) horarios_semana
        nvarchar(1000) turnos_semana
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    operadores_responsaveis {
        bigint id PK
        bigint maquina_id FK
        bigint ordem_producao_id
        bigint usuario_id FK
        nvarchar(12) origem
        datetime inicio
        datetime fim
        datetime encerrado_em
        bigint definido_por_id FK
        bigint encerrado_por_id FK
        bigint apontamento_id
        datetime criado_em
    }
    ordens_producao {
        bigint id PK
        nvarchar(8) c2_filial
        nvarchar(10) c2_num
        nvarchar(4) c2_item
        nvarchar(4) c2_sequen
        nvarchar(20) numero
        nvarchar(30) c2_produto
        nvarchar(4) c2_local
        nvarchar(20) c2_cc
        nvarchar(2) c2_um
        float(53) c2_quant
        float(53) c2_quje
        float(53) c2_perda
        nchar(8) c2_emissao
        nchar(8) c2_datpri
        nchar(8) c2_datprf
        nchar(8) c2_datrf
        nchar(1) c2_tpop
        nchar(1) c2_status
        nvarchar(120) c2_obs
        nchar(1) d_e_l_e_t_
        int r_e_c_n_o_
        nvarchar(20) status
        datetime status_em
        datetime sincronizado_em
        float(53) custo_meta
        nvarchar(2) c2_roteiro
        nvarchar(3) c2_revisao
        decimal(18, quantidade_real
        decimal(18, quantidade_perda
        datetime s_t_a_m_p_
        datetime i_n_s_d_t_
    }
    ordens_servico {
        bigint id PK
        nvarchar(20) unidade
        bigint solicitacao_id FK, UK
        bigint plano_preventiva_id FK
        date prevista_para
        nvarchar(15) tipo
        bigint maquina_id FK
        bigint area_executante_id FK
        nvarchar(20) centro_custo
        nvarchar(120) centro_custo_solicitante
        nvarchar(10) prioridade
        bit maquina_parada
        nvarchar(2000) descricao
        bigint solicitante_id FK
        bigint aprovado_por_id FK
        bigint responsavel_id FK
        nvarchar(20) status
        datetime iniciada_em
        datetime concluida_em
        nvarchar(2000) solucao
        bigint aceite_por_id FK
        datetime aceite_em
        nvarchar(500) aceite_observacao
        nvarchar(500) cancelamento_motivo
        bigint ordem_producao_id FK
        bigint apontamento_estado_id FK
        int total_minutos
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        nvarchar(120) titulo
        nvarchar(10) avaliacao
        bit risco_integridade
        bit automatica
        nvarchar(120) origem_iot
        bigint ferramenta_id FK
        bigint item_ti_id FK
        bigint ativo_manutencao_id FK
        bigint local_id FK
        bigint ferramenta_molde_id FK
        date prazo_entrega
    }
    os_apontamentos_horas {
        bigint id PK
        bigint ordem_servico_id FK
        bigint mantenedor_id FK, UK
        datetime inicio
        datetime fim
        int minutos_normais
        int minutos_extras
        nvarchar(1000) descricao
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        bigint ordem_componente_id FK
        bigint ferr_lote_id FK
    }
    os_areas_executantes {
        bigint id PK
        nvarchar(20) unidade
        nvarchar(20) codigo UK
        nvarchar(80) nome
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        int meta_atendimento_min
        int meta_reparo_min
        int escalar_diretor_atendimento_min
        int escalar_diretor_reparo_min
        bit tocar_so_maquina_parada
    }
    os_assinaturas {
        bigint id PK
        bigint ordem_servico_id FK
        bigint assinado_por_id FK
        bigint registrado_por_id FK
        nvarchar(120) nome_assinante
        nvarchar(10) avaliacao
        nvarchar(max) imagem_png
        datetime criado_em
    }
    os_ativos {
        bigint id PK
        nvarchar(20) unidade
        nvarchar(30) codigo UK
        nvarchar(150) descricao
        nvarchar(60) tipo
        nvarchar(120) local
        nvarchar(20) centro_custo
        nvarchar(100) marca_modelo
        nvarchar(60) numero_serie
        nvarchar(500) observacao
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        bigint local_id FK
    }
    os_checklist {
        bigint id PK
        bigint ordem_servico_id FK
        bigint plano_item_id FK
        smallint ordem
        nvarchar(300) descricao
        nvarchar(3) resposta
        nvarchar(300) observacao
        bigint respondido_por_id FK
        datetime respondido_em
    }
    os_componentes {
        bigint id PK
        nvarchar(20) unidade
        nvarchar(30) codigo UK
        nvarchar(150) descricao
        bigint maquina_id FK
        nvarchar(500) observacao
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    os_escalonamento_cientes {
        bigint id PK
        bigint escalonamento_id FK
        bigint usuario_id FK
        nvarchar(10) origem
        datetime ciente_em
    }
    os_escalonamentos {
        bigint id PK
        nvarchar(12) tipo
        nvarchar(10) nivel
        bigint solicitacao_id FK
        bigint ordem_servico_id FK
        bigint area_executante_id
        nvarchar(60) chave UK
        datetime contagem_desde
        int limite_min
        datetime avisado_em
        datetime resolvido_em
        nvarchar(120) motivo_resolvido
    }
    os_estoque_itens {
        bigint id PK
        bigint ordem_servico_id FK
        bigint produto_id FK
        int quantidade
        decimal(14, valor_unitario
        bigint movimento_saida_id FK
        bigint movimento_devolucao_id FK
        datetime removido_em
        bigint removido_por_id FK
        nvarchar(200) motivo_remocao
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    os_ferramentas {
        bigint id PK
        nvarchar(20) unidade
        nvarchar(30) codigo UK
        nvarchar(150) descricao
        nvarchar(100) marca_modelo
        nvarchar(60) numero_serie
        bigint mantenedor_id FK
        datetime atribuida_em
        nvarchar(500) observacao
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    os_ferramentas_atributos {
        bigint id PK
        bigint ferramenta_id FK
        nvarchar(60) nome
        nvarchar(255) valor
        smallint ordem
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    os_historico {
        bigint id PK
        bigint ordem_servico_id FK
        bigint solicitacao_id FK
        nvarchar(30) acao
        nvarchar(20) status_anterior
        nvarchar(20) status_novo
        nvarchar(1000) observacao
        bigint usuario_id FK
        datetime criado_em
    }
    os_interacao_anexos {
        bigint id PK
        bigint interacao_id FK
        nvarchar(200) nome
        nvarchar(300) caminho
        nvarchar(120) mime
        int tamanho
        datetime criado_em
    }
    os_interacoes {
        bigint id PK
        bigint ordem_servico_id FK
        bigint usuario_id FK
        nvarchar(4000) texto
        datetime criado_em
    }
    os_justificativas_setor {
        bigint id PK
        nvarchar(20) unidade
        nvarchar(120) centro_custo
        date competencia
        nvarchar(1000) texto
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    os_locais {
        bigint id PK
        nvarchar(20) unidade
        nvarchar(30) codigo UK
        nvarchar(120) nome
        nvarchar(60) tipo
        bigint edificacao_id FK
        nvarchar(30) andar
        nvarchar(20) centro_custo
        nvarchar(500) observacao
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    os_mantenedor_areas {
        bigint id PK
        bigint mantenedor_id FK
        bigint area_executante_id FK
        datetime criado_em
        bigint criado_por_id FK
    }
    os_mantenedores {
        bigint id PK
        nvarchar(20) unidade
        bigint usuario_id FK, UK
        nvarchar(120) nome
        nvarchar(20) matricula
        bigint area_executante_id FK
        nvarchar(20) centro_custo
        nvarchar(5) jornada_inicio
        nvarchar(5) jornada_fim
        smallint intervalo_min
        nvarchar(7) dias_semana
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        bigint calendario_id FK
        nvarchar(200) horarios_semana
        nvarchar(max) turnos_semana
        nvarchar(10) tipo_hora
    }
    os_materiais {
        bigint id PK
        bigint ordem_servico_id FK
        nvarchar(30) produto_codigo
        nvarchar(200) descricao
        decimal(14, quantidade
        nvarchar(4) um
        nvarchar(12) status
        nvarchar(30) solicitacao_compra
        decimal(18, custo_unitario
        nvarchar(500) observacao
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    os_ordem_componentes {
        bigint id PK
        bigint ordem_servico_id FK
        bigint componente_id FK
        nvarchar(10) prioridade
        date prazo
        tinyint percentual
        nvarchar(12) situacao
        datetime concluido_em
        nvarchar(500) cancelamento_motivo
        nvarchar(500) observacao
        datetime excluido_em
        bigint excluido_por_id FK
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    os_ordem_mantenedores {
        bigint id PK
        bigint ordem_servico_id FK
        bigint mantenedor_id FK
        datetime criado_em
        bigint criado_por_id FK
    }
    os_plano_preventiva_responsaveis {
        bigint id PK
        bigint plano_preventiva_id FK
        bigint mantenedor_id FK
        smallint ordem
        datetime criado_em
        bigint criado_por_id FK
    }
    os_planos_itens {
        bigint id PK
        bigint plano_preventiva_id FK
        smallint ordem
        nvarchar(300) descricao
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    os_planos_preventiva {
        bigint id PK
        nvarchar(20) unidade
        nvarchar(20) codigo UK
        nvarchar(200) descricao
        bigint maquina_id FK
        bigint area_executante_id FK
        bigint responsavel_id FK
        nvarchar(10) prioridade
        nvarchar(10) periodicidade
        nvarchar(12) meses
        smallint dia_mes
        date proxima_em
        smallint antecedencia_dias
        int duracao_prevista_min
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        datetime excluido_em
        bigint excluido_por_id FK
        nvarchar(20) centro_custo
    }
    os_recusas_aplicativo {
        bigint id PK
        bigint solicitacao_id FK
        bigint usuario_id FK
        datetime criado_em
    }
    os_sugestoes_descricao {
        bigint id PK
        nvarchar(20) unidade
        nvarchar(200) texto
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        bigint maquina_id FK
        bigint local_id FK
    }
    paradas {
        bigint id PK
        bigint maquina_id FK
        bigint motivo_id FK
        datetime inicio
        datetime fim
        nvarchar(500) observacao
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    pedidos_compra {
        bigint id PK
        nvarchar(20) unidade
        bigint solicitacao_material_id FK
        bigint ordem_servico_id FK
        nvarchar(8) filial
        nvarchar(20) centro_custo_origem
        nvarchar(20) centro_custo_destino
        nvarchar(500) observacao
        nvarchar(25) status
        nvarchar(10) numero_pedido
        nvarchar(1000) mensagem
        datetime integrado_em
        nvarchar(120) aprovador
        datetime aprovado_em
        datetime concluido_em
        decimal(18, valor_total
        datetime consultado_em
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        nvarchar(12) tipo
    }
    pedidos_compra_aprovacoes {
        bigint id PK
        nvarchar(8) cr_filial
        nvarchar(50) cr_num
        nvarchar(2) cr_tipo
        nvarchar(2) cr_nivel
        nvarchar(10) cr_user
        nvarchar(10) cr_aprov
        nvarchar(10) cr_grupo
        nvarchar(2) cr_status
        nchar(8) cr_emissao
        nchar(8) cr_datalib
        float(53) cr_total
        nvarchar(10) cr_userlib
        nvarchar(60) aprovador_nome
        datetime s_t_a_m_p_
        datetime i_n_s_d_t_
        int r_e_c_n_o_ UK
        datetime sincronizado_em
    }
    pedidos_compra_itens {
        bigint id PK
        bigint pedido_compra_id FK
        bigint solicitacao_material_item_id FK
        nvarchar(4) item
        nvarchar(30) produto_codigo
        nvarchar(120) produto_descricao
        nvarchar(4) um
        decimal(14, quantidade
        nvarchar(250) observacao
        decimal(18, valor_unitario
        decimal(18, valor_total
        decimal(14, quantidade_entregue
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        nvarchar(10) pedido_gerado
    }
    pedidos_compra_protheus {
        bigint id PK
        nvarchar(8) c7_filial
        nchar(1) c7_tipo
        nvarchar(10) c7_num
        nvarchar(4) c7_item
        nvarchar(30) c7_produto
        nvarchar(60) c7_descri
        nvarchar(2) c7_um
        float(53) c7_quant
        float(53) c7_preco
        float(53) c7_total
        float(53) c7_quje
        nchar(8) c7_emissao
        nchar(8) c7_datprf
        nvarchar(10) c7_fornece
        nvarchar(4) c7_loja
        nvarchar(3) c7_cond
        nvarchar(20) c7_cc
        nvarchar(4) c7_local
        nvarchar(120) c7_obs
        nvarchar(10) c7_numsc
        nchar(1) c7_conapro
        nvarchar(10) c7_aprov
        nchar(1) c7_residuo
        nchar(1) c7_encer
        nvarchar(10) c7_user
        nvarchar(30) c7_contato
        int c7_moeda
        float(53) c7_vldesc
        float(53) c7_valipi
        bigint fornecedor_id
        datetime s_t_a_m_p_
        datetime i_n_s_d_t_
        int r_e_c_n_o_ UK
        datetime sincronizado_em
        nvarchar(20) c7_xccori
        nvarchar(20) c7_cc_des
        nvarchar(60) comprador_nome
    }
    pedidos_venda {
        bigint id PK
        nvarchar(8) c5_filial
        nvarchar(10) c5_num
        nchar(1) c5_tipo
        nvarchar(10) c5_cliente
        nvarchar(4) c5_lojacli
        nvarchar(60) cliente_nome
        nvarchar(3) c5_condpag
        nchar(8) c5_emissao
        nvarchar(10) c5_vend1
        nvarchar(10) c5_transp
        nvarchar(9) c5_nota
        nvarchar(3) c5_serie
        nchar(1) c5_liberok
        nvarchar(4) c6_item
        nvarchar(30) c6_produto
        nvarchar(60) c6_descri
        nvarchar(2) c6_um
        float(53) c6_qtdven
        float(53) c6_prcven
        float(53) c6_valor
        float(53) c6_qtdent
        nchar(8) c6_entreg
        nvarchar(3) c6_tes
        nvarchar(4) c6_local
        nvarchar(9) c6_nota
        nvarchar(3) c6_serie
        nchar(8) c6_datfat
        nvarchar(2) c6_blq
        nvarchar(10) c6_numop
        nvarchar(4) c6_itemop
        nvarchar(20) c6_pedcli
        nvarchar(12) situacao
        int c5_recno
        int r_e_c_n_o_ UK
        datetime sincronizado_em
        bigint cliente_id
        nvarchar(2) c6_oper
        nvarchar(3) c5_xstex
        nchar(8) c5_xdtax
        nchar(8) c5_xdtal
        nchar(8) c5_xdtex
        nchar(8) c5_xdtec
        nchar(8) c5_xdtat
        nchar(8) c5_xdtaf
        nchar(8) c5_xdtft
        nchar(8) c5_xdt996
    }
    pedidos_venda_etapas {
        bigint id PK
        nvarchar(8) c5_filial
        nvarchar(10) c5_num
        nvarchar(10) c5_cliente
        nvarchar(4) c5_lojacli
        nvarchar(60) cliente_nome
        nchar(8) c5_emissao
        nvarchar(30) etapa
        datetime etapa_desde
        bit parcial
        float(53) valor_total
        float(53) valor_saldo
        float(53) valor_faturado
        nchar(8) entrega_prevista
        nchar(8) faturado_em
        datetime calculado_em
        nvarchar(3) status_protheus
        nchar(8) dt_ax
        nchar(8) dt_al
        nchar(8) dt_ex
        nchar(8) dt_ec
        nchar(8) dt_at
        nchar(8) dt_af
        nchar(8) dt_ft
        nchar(8) dt_996
    }
    pedidos_venda_etapas_vistas {
        bigint id PK
        nvarchar(8) c5_filial
        nvarchar(10) c5_num
        nvarchar(4) c6_item
        nvarchar(30) etapa
        datetime primeira_vez
        datetime ultima_vez
    }
    pedidos_venda_liberacoes {
        bigint id PK
        nvarchar(8) c9_filial
        nvarchar(10) c9_pedido
        nvarchar(4) c9_item
        nvarchar(3) c9_sequen
        nvarchar(30) c9_produto
        float(53) c9_qtdlib
        float(53) c9_prcven
        nchar(8) c9_datalib
        nvarchar(2) c9_blest
        nvarchar(2) c9_blcred
        nvarchar(9) c9_nfiscal
        nvarchar(3) c9_serienf
        nvarchar(max) extras
        nchar(8) c5_emissao
        int r_e_c_n_o_ UK
        datetime sincronizado_em
        nvarchar(2) c9_blwms
        nvarchar(6) c9_iddcf
        nvarchar(6) c9_carga
    }
    pedidos_venda_movimento_dia {
        bigint id PK
        nchar(8) dia
        nvarchar(20) indicador
        float(53) quantidade
        float(53) valor
        int pedidos
        int itens
    }
    pedidos_venda_notas {
        bigint id PK
        nvarchar(8) d2_filial
        nvarchar(10) d2_pedido
        nvarchar(4) d2_itempv
        nvarchar(9) d2_doc
        nvarchar(3) d2_serie
        nvarchar(30) d2_cod
        nchar(8) d2_emissao
        float(53) d2_quant
        float(53) d2_prcven
        float(53) d2_total
        nchar(8) c5_emissao
        int r_e_c_n_o_ UK
        datetime sincronizado_em
    }
    pedidos_venda_partes {
        bigint id PK
        nvarchar(8) c5_filial
        nvarchar(10) c5_num
        nvarchar(4) c6_item
        nvarchar(30) etapa
        float(53) quantidade
        float(53) valor
        datetime desde
        nchar(8) dia_referencia
    }
    pedidos_venda_produtividade {
        bigint id PK
        nchar(8) dia
        nvarchar(20) atividade
        nvarchar(6) funcionario
        nvarchar(30) funcionario_nome
        float(53) quantidade
        float(53) valor
        int movimentos
        int pedidos
        int itens
        int minutos
    }
    pedidos_venda_tempos {
        bigint id PK
        nvarchar(8) c5_filial
        nvarchar(10) c5_num
        nvarchar(4) c6_item
        nvarchar(30) etapa
        datetime inicio
        datetime fim
        int minutos
        nvarchar(20) origem
    }
    pedidos_venda_volumes {
        bigint id PK
        nvarchar(8) dcu_filial
        nvarchar(10) dcu_pedido
        nvarchar(6) dcu_carga
        nvarchar(6) dcu_codmnt
        nvarchar(10) dcu_codvol
        nchar(8) dcu_datini
        nvarchar(8) dcu_horini
        nchar(8) dcu_datfim
        nvarchar(8) dcu_horfim
        nvarchar(6) dcu_operad
        nvarchar(30) dcu_nomope
        nchar(1) dcu_stconf
        nchar(1) dcu_origem
        nvarchar(9) dcu_docto
        nchar(8) c5_emissao
        int r_e_c_n_o_ UK
        datetime sincronizado_em
    }
    pedidos_venda_wms {
        bigint id PK
        nvarchar(8) d12_filial
        nvarchar(10) d12_doc
        nvarchar(4) d12_serie
        nvarchar(30) d12_produt
        nvarchar(6) d12_iddcf
        nvarchar(10) d12_idmov
        nchar(1) d12_status
        nvarchar(3) d12_servic
        nvarchar(3) d12_tarefa
        nvarchar(3) d12_ativid
        nvarchar(2) d12_ordati
        float(53) d12_qtdori
        float(53) d12_qtdmov
        nchar(8) d12_dtgera
        nvarchar(8) d12_hrgera
        nchar(8) d12_datini
        nvarchar(8) d12_horini
        nchar(8) d12_datfim
        nvarchar(8) d12_horfim
        nvarchar(6) d12_rechum
        nvarchar(30) recurso_nome
        nvarchar(15) d12_endori
        nvarchar(15) d12_enddes
        nvarchar(6) d12_carga
        nchar(8) c5_emissao
        int r_e_c_n_o_ UK
        datetime sincronizado_em
    }
    perdas_op {
        bigint id PK
        bigint ordem_producao_id FK
        bigint maquina_id FK
        date dia
        decimal(18, quantidade
        decimal(18, peso
        decimal(18, peso_unitario
        nvarchar(12) origem
        nvarchar(500) observacao
        datetime excluido_em
        bigint excluido_por_id FK
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        tinyint turno
        nvarchar(30) defeito
    }
    plantas {
        bigint id PK
        nvarchar(20) codigo UK
        nvarchar(120) nome
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        nvarchar(20) unidade
    }
    portaria_de_para_usuarios {
        bigint id PK
        int cd_func UK
        bigint usuario_id FK
        nvarchar(20) origem
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    portaria_eventos {
        bigint id PK
        nvarchar(10) tabela
        int registro_id
        nvarchar(30) acao
        nvarchar(255) detalhe
        bigint usuario_id FK
        nvarchar(45) ip
        datetime em
    }
    portaria_fornecedores {
        bigint id PK
        nvarchar(14) cnpj UK
        nvarchar(50) nome
        nvarchar(20) origem
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        datetime nome_confirmado_em
        bigint nome_confirmado_por_id FK
    }
    portaria_frota_desativados {
        int veiculo_id PK
        datetime desativado_em
        bigint desativado_por_id FK
    }
    portaria_gestor_veiculos {
        bigint id PK
        bigint usuario_id FK
        nvarchar(50) veiculo
        nvarchar(50) placa
        nvarchar(50) placa_normalizada
        bit ativo
        nvarchar(20) origem
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    portaria_importacoes {
        bigint id PK
        nvarchar(20) situacao
        nvarchar(10) tabela_atual
        nvarchar(max) progresso
        nvarchar(max) mensagem
        bigint usuario_id FK
        datetime iniciado_em
        datetime sinal_em
        datetime concluido_em
    }
    portaria_motorista_veiculos {
        bigint id PK
        bigint motorista_id FK
        nvarchar(50) veiculo
        nvarchar(50) placa
        nvarchar(50) placa_normalizada
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    portaria_motoristas {
        bigint id PK
        nvarchar(50) rg
        nvarchar(50) rg_normalizado UK
        nvarchar(50) nome
        nvarchar(50) telefone
        bit ativo
        nvarchar(20) origem
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    portaria_nota_visitas {
        bigint id PK
        int nota_id UK
        int visita_id
        datetime criado_em
    }
    portaria_notas_em_maos {
        int nota_id PK
        datetime criado_em
        bigint criado_por_id FK
    }
    produtos {
        bigint id PK
        nvarchar(40) codigo UK
        nvarchar(200) descricao
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    produtos_protheus {
        bigint id PK
        nvarchar(8) b1_filial
        nvarchar(30) b1_cod
        nvarchar(120) b1_desc
        nvarchar(2) b1_tipo
        nvarchar(2) b1_um
        nvarchar(10) b1_grupo
        nchar(1) b1_msblql
        nchar(1) d_e_l_e_t_
        int r_e_c_n_o_
        datetime sincronizado_em
        float(53) b1_qb
        float(53) b1_peso
        nchar(1) b1_import
        nchar(1) b1_origem
        nvarchar(10) b1_tipobn
    }
    registros_login {
        bigint id PK
        bigint usuario_id FK
        nvarchar(320) email
        datetime data_hora
        bit sucesso
        nvarchar(200) motivo
        nvarchar(45) ip
        nvarchar(400) navegador
        nvarchar(30) evento
    }
    regras_etapa_pedido {
        bigint id PK
        nvarchar(30) etapa
        nvarchar(10) campo
        nvarchar(12) operador
        nvarchar(200) valores
        nvarchar(200) observacao
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    rh_aniversariantes {
        bigint id PK
        bigint lista_id FK
        tinyint dia
        nvarchar(150) nome
        nvarchar(100) setor
        nvarchar(30) registro
        bigint usuario_id FK
        nvarchar(10) vinculo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    rh_aniversariantes_listas {
        bigint id PK
        smallint ano
        tinyint mes
        nvarchar(200) arquivo_nome
        int total
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    rh_aniversarios_postagens {
        bigint id PK
        nvarchar(10) dia UK
        bigint id_post
        int total
        datetime criado_em
    }
    roteiros_operacao {
        bigint id PK
        nvarchar(8) g2_filial
        nvarchar(30) g2_produto
        nvarchar(4) g2_codigo
        nvarchar(4) g2_operac
        nvarchar(120) g2_descri
        nvarchar(10) g2_recurso
        nvarchar(10) g2_ctrab
        nvarchar(10) g2_ferram
        nchar(1) g2_tpoper
        float(53) g2_setup
        float(53) g2_tempad
        float(53) g2_lotepad
        float(53) g2_maoobra
        nchar(1) d_e_l_e_t_
        int r_e_c_n_o_
        datetime sincronizado_em
    }
    sincronizacoes {
        bigint id PK
        nvarchar(40) chave
        nvarchar(160) origem
        nvarchar(20) disparo
        bigint usuario_id FK
        datetime iniciado_em
        datetime terminado_em
        nvarchar(20) situacao
        int lidos
        int novos
        int atualizados
        int ignorados
        nvarchar(1000) mensagem
        int excluidos
        datetime sinal_em
        bigint ultimo_recno
    }
    sincronizacoes_completas {
        nvarchar(60) chave PK
        datetime ultima_completa_em
    }
    site_assuntos_contato {
        bigint id PK
        nvarchar(100) nome
        nvarchar(255) descricao
        int ordem
        bit ativo
        datetime excluido_em
        bigint excluido_por_id FK
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    site_contatos {
        bigint id PK
        nvarchar(30) perfil
        nvarchar(120) nome
        nvarchar(150) email
        nvarchar(30) telefone
        nvarchar(120) cidade
        nvarchar(120) assunto
        nvarchar(4000) mensagem
        nvarchar(255) pagina
        nvarchar(45) ip
        nvarchar(255) navegador
        datetime criado_em
        bigint assunto_id FK
        nvarchar(20) situacao
        bigint responsavel_id FK
        datetime lido_em
        datetime aviso_enviado_em
        int aviso_tentativas
        nvarchar(500) aviso_erro
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    site_curriculos {
        bigint id PK
        bigint oportunidade_id FK
        nvarchar(120) oportunidade_titulo
        nvarchar(120) nome
        nvarchar(150) email
        nvarchar(30) telefone
        nvarchar(100) cidade
        nvarchar(80) area_interesse
        nvarchar(255) linkedin
        nvarchar(max) mensagem
        nvarchar(255) arquivo
        nvarchar(150) arquivo_nome
        nvarchar(100) arquivo_tipo
        int arquivo_bytes
        nvarchar(20) situacao
        bigint responsavel_id FK
        nvarchar(45) ip
        nvarchar(255) navegador
        datetime recebido_em
        datetime lido_em
        datetime aviso_enviado_em
        int aviso_tentativas
        nvarchar(500) aviso_erro
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    site_destinatarios {
        bigint id PK
        nvarchar(20) origem
        bigint origem_id
        bigint usuario_id FK
        nvarchar(150) email
        datetime criado_em
    }
    site_eventos {
        bigint id PK
        nvarchar(20) registro
        bigint registro_id
        nvarchar(20) tipo
        nvarchar(max) texto
        bigint usuario_id FK
        datetime criado_em
    }
    site_oportunidades {
        bigint id PK
        nvarchar(120) titulo
        nvarchar(80) area
        nvarchar(100) local
        nvarchar(30) tipo_contratacao
        nvarchar(20) modalidade
        nvarchar(max) descricao
        nvarchar(max) requisitos
        nvarchar(max) beneficios
        nvarchar(20) situacao
        date publicar_ate
        datetime publicada_em
        datetime excluido_em
        bigint excluido_por_id FK
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    smtp_configuracao {
        bigint id PK
        nvarchar(150) host
        int porta
        nvarchar(10) criptografia
        nvarchar(150) usuario
        nvarchar(max) senha
        nvarchar(150) remetente_email
        nvarchar(100) remetente_nome
        int tempo_limite
        bit verificar_certificado
        bit ativo
        datetime ultimo_teste_em
        bit ultimo_teste_ok
        nvarchar(500) ultimo_teste_erro
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    solicitacoes_material {
        bigint id PK
        nvarchar(20) unidade
        bigint solicitante_id FK
        nvarchar(12) status
        nvarchar(1000) observacao
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    solicitacoes_material_itens {
        bigint id PK
        bigint solicitacao_material_id FK
        nvarchar(30) produto_codigo
        nvarchar(120) produto_descricao
        nvarchar(4) um
        nvarchar(20) centro_custo
        decimal(14, quantidade_solicitada
        nvarchar(10) prioridade
        nvarchar(1000) observacao
        nvarchar(12) status
        decimal(14, quantidade_aprovada
        nvarchar(500) motivo_reprovacao
        bigint aprovado_por_id FK
        datetime aprovado_em
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    solicitacoes_servico {
        bigint id PK
        nvarchar(20) unidade
        bigint solicitante_id FK
        nvarchar(15) tipo
        bigint maquina_id FK
        bigint area_executante_id FK
        nvarchar(20) centro_custo
        nvarchar(120) centro_custo_solicitante
        nvarchar(10) prioridade
        bit maquina_parada
        nvarchar(2000) descricao
        nvarchar(12) status
        bigint analisado_por_id FK
        datetime analisado_em
        nvarchar(500) motivo_rejeicao
        bigint apontamento_estado_id FK
        bigint ordem_producao_id FK
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        nvarchar(120) titulo
        bit risco_integridade
        bit automatica
        nvarchar(120) origem_iot
        bigint ferramenta_id FK
        bigint item_ti_id FK
        bigint ativo_manutencao_id FK
        bigint componente_id FK
        bigint local_id FK
        bigint ferramenta_molde_id FK
        date prazo_entrega
        tinyint aprovacao_nivel
        bigint aprovado_projetos_por_id FK
        datetime aprovado_projetos_em
    }
    ss_anexos {
        bigint id PK
        bigint solicitacao_id FK
        bigint usuario_id FK
        nvarchar(200) nome
        nvarchar(300) caminho
        nvarchar(120) mime
        bigint tamanho
        datetime criado_em
    }
    sugestoes {
        bigint id PK
        bigint usuario_id FK
        nvarchar(20) tipo
        nvarchar(60) modulo
        nvarchar(150) titulo
        nvarchar(max) descricao
        nvarchar(300) arquivo
        nvarchar(50) arquivo_tipo
        nvarchar(300) pagina
        nvarchar(20) situacao
        nvarchar(max) resposta
        bigint respondido_por_id FK
        datetime respondido_em
        datetime autor_leu_em
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    teams_bot_conversas {
        bigint id PK
        bigint usuario_id FK, UK
        nvarchar(400) conversa_id
        nvarchar(300) service_url
        datetime criado_em
        datetime atualizado_em
    }
    teams_conta {
        bigint id PK
        nvarchar(36) conta_oid
        nvarchar(320) conta_email
        nvarchar(200) conta_nome
        nvarchar(max) refresh_token
        nvarchar(max) access_token
        datetime token_expira_em
        nvarchar(1000) escopos
        datetime conectado_em
        bigint conectado_por_id FK
        datetime ultimo_uso_em
        nvarchar(1000) ultimo_erro
        datetime criado_em
        datetime atualizado_em
    }
    teams_faltas_estado {
        bigint falta_id PK
        nchar(1) zb5_status
        float(53) zb5_qtdsol
        float(53) zb5_qtdate
        nvarchar(16) zb5_produt
        nvarchar(6) zb5_pedido
        bit excluida
        datetime visto_em
    }
    teams_gatilho_avisos {
        bigint id PK
        bigint gatilho_id FK
        nvarchar(200) chave
        bigint registro_id
        nvarchar(max) texto
        nvarchar(20) situacao
        smallint tentativas
        nvarchar(2000) enviados
        nvarchar(1000) erro
        datetime criado_em
        datetime enviado_em
        bigint usuario_id FK
    }
    teams_gatilho_destinos {
        bigint id PK
        bigint gatilho_id FK
        nvarchar(20) tipo
        bigint usuario_id FK
        nvarchar(400) grupo_ref
        nvarchar(300) grupo_nome
        datetime criado_em
    }
    teams_gatilhos {
        bigint id PK
        nvarchar(60) chave UK
        bit ativo
        datetime ativado_em
        bigint ultimo_id
        datetime verificado_em
        bigint atualizado_por_id FK
        datetime criado_em
        datetime atualizado_em
    }
    teams_mensagens {
        bigint id PK
        nvarchar(20) destino_tipo
        bigint usuario_id FK
        nvarchar(400) destino_ref
        nvarchar(300) destino_nome
        nvarchar(max) texto
        nvarchar(20) status
        nvarchar(1000) erro
        nvarchar(200) chat_id
        nvarchar(100) mensagem_id
        nvarchar(320) remetente_email
        bigint enviado_por_id FK
        datetime criado_em
        bigint gatilho_id FK
    }
    ti_descricoes {
        bigint id PK
        nvarchar(20) unidade
        bigint tipo_id FK
        nvarchar(150) descricao
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    ti_item_atributos {
        bigint id PK
        bigint item_id FK
        nvarchar(60) nome
        nvarchar(255) valor
        int ordem
        datetime criado_em
        datetime atualizado_em
    }
    ti_itens {
        bigint id PK
        nvarchar(20) unidade
        nvarchar(20) categoria
        bigint tipo_id FK
        nvarchar(30) patrimonio
        nvarchar(150) descricao
        nvarchar(60) marca
        nvarchar(80) modelo
        nvarchar(80) numero_serie
        nvarchar(60) hostname
        nvarchar(max) especificacao
        nvarchar(255) acessorios
        nvarchar(20) centro_custo
        nvarchar(100) local
        bigint responsavel_id FK
        datetime responsavel_desde
        nvarchar(20) situacao
        date data_compra
        nvarchar(30) nota_fiscal
        nvarchar(100) fornecedor
        date garantia_ate
        decimal(14, valor
        nvarchar(255) licenca_chave
        int quantidade_licencas
        date vencimento
        nvarchar(20) linha_numero
        nvarchar(40) operadora
        nvarchar(80) plano
        bigint vinculado_item_id FK
        nvarchar(500) observacao
        datetime baixado_em
        nvarchar(255) motivo_baixa
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        bigint descricao_id FK
    }
    ti_licenca_atribuicoes {
        bigint id PK
        bigint licenca_id FK
        bigint item_id FK
        bigint usuario_id FK
        datetime atribuida_em
        bigint atribuida_por_id FK
        datetime removida_em
        bigint removida_por_id FK
        nvarchar(255) observacao
    }
    ti_movimentacoes {
        bigint id PK
        bigint item_id FK
        nvarchar(30) campo
        nvarchar(255) valor_anterior
        nvarchar(255) valor_novo
        nvarchar(500) observacao
        bigint usuario_id FK
        datetime criado_em
    }
    ti_termo_testemunhas {
        bigint id PK
        bigint termo_id FK
        tinyint ordem
        bigint usuario_id FK
        nvarchar(120) nome
        nvarchar(30) rg
        nvarchar(max) imagem_png
        datetime assinado_em
        bigint registrado_por_id FK
        bit presencial
        nvarchar(45) assinado_ip
        bigint definido_por_id FK
        datetime criado_em
    }
    ti_termos {
        bigint id PK
        bigint item_id FK
        bigint usuario_id FK
        nvarchar(20) status
        nvarchar(max) conteudo
        bigint gerado_por_id FK
        datetime criado_em
        datetime assinado_em
        nvarchar(120) nome_assinante
        nvarchar(max) imagem_png
        bigint registrado_por_id FK
        bit presencial
        nvarchar(45) assinado_ip
        nvarchar(255) assinado_navegador
        datetime cancelado_em
        nvarchar(255) motivo_cancelamento
    }
    ti_tipos {
        bigint id PK
        nvarchar(20) unidade
        nvarchar(20) categoria
        nvarchar(60) nome
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    tipos_operacao_pedido {
        bigint id PK
        nvarchar(3) codigo UK
        nvarchar(80) descricao
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    titulos_pagar_compra {
        bigint id PK
        nvarchar(8) e2_filial
        nvarchar(3) e2_prefixo
        nvarchar(12) e2_num
        nvarchar(3) e2_parcela
        nvarchar(3) e2_tipo
        nvarchar(10) e2_fornece
        nvarchar(4) e2_loja
        nchar(8) e2_emissao
        nchar(8) e2_vencrea
        nchar(8) e2_baixa
        float(53) e2_valor
        float(53) e2_saldo
        nvarchar(40) e2_hist
        nvarchar(10) e2_origem
        datetime s_t_a_m_p_
        datetime i_n_s_d_t_
        int r_e_c_n_o_ UK
        datetime sincronizado_em
    }
    tokens_aplicativo {
        bigint id PK
        bigint usuario_id FK
        nchar(64) token_hash UK
        nvarchar(120) dispositivo
        nvarchar(20) versao_app
        datetime criado_em
        datetime ultimo_uso_em
        datetime revogado_em
    }
    turnos {
        bigint id PK
        nvarchar(60) nome UK
        time inicio
        time fim
        bit ativo
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    uso_apis {
        bigint id PK
        datetime hora
        nvarchar(20) api
        nvarchar(150) rota
        nvarchar(7) metodo
        smallint faixa
        int chamadas
        bigint duracao_total_ms
        int duracao_max_ms
    }
    usuario_documentos {
        bigint id PK
        bigint usuario_id FK, UK
        nvarchar(40) nacionalidade
        nvarchar(max) rg
        nvarchar(max) cpf
        nvarchar(max) endereco
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
    }
    usuario_favoritos {
        bigint id PK
        bigint usuario_id FK
        nvarchar(150) rota
        int ordem
        datetime criado_em
    }
    usuario_perfis {
        bigint id PK
        bigint usuario_id FK
        nvarchar(30) perfil
        datetime criado_em
        bigint criado_por_id FK
    }
    usuario_permissoes {
        bigint usuario_id PK, FK
        nvarchar(60) permissao PK
        datetime criado_em
        bigint criado_por_id FK
    }
    usuarios {
        bigint id PK
        nvarchar(36) entra_oid UK
        nvarchar(36) entra_tenant_id
        nvarchar(200) nome
        nvarchar(320) email
        nvarchar(20) perfil
        bit ativo
        datetime ultimo_login_em
        datetime criado_em
        datetime atualizado_em
        nvarchar(120) setor
        nvarchar(120) cargo
        nvarchar(320) email_contato
        nvarchar(40) celular
        nvarchar(60) matricula
        nvarchar(255) foto
        datetime foto_atualizada_em
        datetime perfil_entra_em
        nvarchar(120) departamento
        nvarchar(120) local_escritorio
        nvarchar(200) gerente_nome
        nvarchar(320) gerente_email
        nvarchar(25) usuario_protheus
        nvarchar(20) id_protheus
        datetime ultimo_acesso_em
        datetime boas_vindas_em
        bit permite_app
        nvarchar(200) foto_entra_etag
        bit menu_favoritos_recolhido
        bit entra_conta_habilitada
        datetime entra_situacao_em
        datetime bloqueado_no_portal_em
        nvarchar(20) centro_custo_manual
        datetime centro_custo_manual_em
        bigint centro_custo_manual_por_id
        nvarchar(5) logoff_automatico
    }
    usuarios_protheus {
        bigint id PK
        nvarchar(10) codigo UK
        nvarchar(25) login
        nvarchar(60) nome
        nvarchar(100) email
        bit bloqueado
        datetime sincronizado_em
    }
    versoes_aplicativo {
        bigint id PK
        int codigo UK
        nvarchar(40) nome
        nvarchar(255) arquivo
        bigint tamanho
        nvarchar(64) sha256
        bit obrigatoria
        bit ativo
        nvarchar(1000) observacao
        nvarchar(20) unidade
        datetime criado_em
        bigint criado_por_id FK
        datetime atualizado_em
        bigint atualizado_por_id FK
        datetime excluido_em
        bigint excluido_por_id FK
    }
    usuarios ||--o{ acessos_auditoria_eventos : "usuario_id"
    usuarios ||--o{ acessos_paginas : "usuario_id"
    usuarios ||--o{ acessos_revisoes : "usuario_id"
    usuarios ||--o{ acessos_revisoes : "revisado_por_id"
    maquinas ||--o{ apontamentos : "maquina_id"
    turnos |o--o{ apontamentos : "turno_id"
    produtos |o--o{ apontamentos : "produto_id"
    maquinas ||--o{ apontamentos_estado : "maquina_id"
    legendas ||--o{ apontamentos_estado : "legenda_id"
    ordens_producao |o--o{ apontamentos_estado : "ordem_producao_id"
    dispositivos_iot |o--o{ apontamentos_estado : "iot_dispositivo_id"
    solicitacoes_servico |o--o{ apontamentos_estado : "solicitacao_vinculada_id"
    usuarios |o--o{ apontamentos_estado : "operador_responsavel_id"
    usuarios ||--o{ assistente_conversas : "usuario_id"
    assistente_conversas ||--o{ assistente_perguntas : "conversa_id"
    usuarios ||--o{ assistente_perguntas : "usuario_id"
    biblioteca_livros ||--o{ biblioteca_emprestimos : "livro_id"
    usuarios |o--o{ biblioteca_emprestimos : "usuario_id"
    usuarios |o--o{ biblioteca_emprestimos : "emprestado_por_id"
    usuarios |o--o{ biblioteca_emprestimos : "devolvido_por_id"
    biblioteca_autores |o--o{ biblioteca_livros : "autor_id"
    biblioteca_editoras |o--o{ biblioteca_livros : "editora_id"
    biblioteca_categorias |o--o{ biblioteca_livros : "categoria_id"
    biblioteca_localizacoes |o--o{ biblioteca_livros : "localizacao_id"
    biblioteca_doadores |o--o{ biblioteca_livros : "doador_id"
    biblioteca_livros ||--o{ biblioteca_reservas : "livro_id"
    usuarios ||--o{ biblioteca_reservas : "usuario_id"
    biblioteca_emprestimos |o--o{ biblioteca_reservas : "emprestimo_id"
    usuarios |o--o{ biblioteca_reservas : "cancelada_por_id"
    calendarios ||--o{ calendario_dias : "calendario_id"
    usuarios |o--o{ cardapio_opcoes_light : "excluido_por_id"
    usuarios ||--o{ cardapio_pedidos_light : "usuario_id"
    cardapio_opcoes_light ||--o{ cardapio_pedidos_light : "opcao_id"
    usuarios |o--o{ compras_aprovadores : "usuario_id"
    usuarios |o--o{ compras_pedido_tags : "removido_por_id"
    maquinas ||--o{ consumos_materiais : "maquina_id"
    ordens_producao ||--o{ consumos_materiais : "ordem_producao_id"
    usuarios |o--o{ consumos_materiais : "excluido_por_id"
    usuarios |o--o{ consumos_materiais : "aprovado_por_id"
    consumos_materiais ||--o{ consumos_materiais_itens : "consumo_material_id"
    usuarios |o--o{ controle_apis_historico : "usuario_id"
    maquinas |o--o{ dispositivos_iot : "maquina_id"
    plantas ||--o{ edificacoes : "planta_id"
    usuarios |o--o{ entra_sincronizacao_agenda : "executar_agora_por_id"
    usuarios ||--o{ entra_sincronizacao_historico : "alterado_por_id"
    entra_sincronizacoes |o--o{ entra_sincronizacao_mudancas : "sincronizacao_id"
    usuarios |o--o{ entra_sincronizacao_mudancas : "usuario_id"
    grupos |o--o{ entra_sincronizacao_mudancas : "grupo_id"
    usuarios |o--o{ entra_sincronizacao_mudancas : "feito_por_id"
    usuarios |o--o{ entra_sincronizacoes : "solicitado_por_id"
    usuarios |o--o{ erros_apis : "usuario_id"
    estoque_produtos ||--o{ estoque_movimentacoes : "produto_id"
    ordens_servico |o--o{ estoque_movimentacoes : "ordem_servico_id"
    usuarios |o--o{ estoque_movimentacoes : "usuario_id"
    ferr_componentes ||--o{ ferr_componente_etapas : "ferr_componente_id"
    ferr_etapas ||--o{ ferr_componente_etapas : "etapa_id"
    usuarios |o--o{ ferr_componente_etapas : "concluida_por_id"
    solicitacoes_servico ||--o{ ferr_componentes : "solicitacao_id"
    ordens_servico |o--o{ ferr_componentes : "ordem_servico_id"
    os_ordem_componentes |o--o{ ferr_componentes : "ordem_componente_id"
    os_componentes ||--o{ ferr_componentes : "componente_id"
    ferr_etapas |o--o{ ferr_componentes : "etapa_atual_id"
    usuarios |o--o{ ferr_componentes : "excluido_por_id"
    ferr_componentes ||--o{ ferr_lotes : "ferr_componente_id"
    ferr_etapas |o--o{ ferr_lotes : "etapa_atual_id"
    usuarios ||--o{ filtros_usuarios : "usuario_id"
    grupos ||--o{ grupo_permissoes : "grupo_id"
    grupos ||--o{ grupo_usuario : "grupo_id"
    usuarios ||--o{ grupo_usuario : "usuario_id"
    usuarios |o--o{ integra_cegonhas : "usuario_id"
    usuarios |o--o{ integra_comentarios : "excluido_por_id"
    grupos |o--o{ integra_de_para_grupos : "grupo_id"
    usuarios |o--o{ integra_eventos : "usuario_id"
    usuarios |o--o{ integra_imagens : "enviado_por_id"
    usuarios |o--o{ integra_importacoes : "usuario_id"
    usuarios ||--o{ integra_leituras : "usuario_id"
    usuarios |o--o{ integra_postagens : "publicado_por_id"
    usuarios |o--o{ integra_postagens : "editado_por_id"
    usuarios |o--o{ integra_postagens : "excluido_por_id"
    grupos |o--o{ integra_publicos : "grupo_id"
    usuarios |o--o{ integra_tags_desativadas : "desativada_por_id"
    os_areas_executantes |o--o{ legendas : "abre_ss_area_executante_id"
    plantas ||--o{ linhas : "planta_id"
    edificacoes |o--o{ linhas : "edificacao_id"
    linhas |o--o{ maquinas : "linha_id"
    dispositivos_iot |o--o{ maquinas : "iot1_dispositivo_id"
    dispositivos_iot |o--o{ maquinas : "iot2_dispositivo_id"
    dispositivos_iot |o--o{ maquinas : "iot3_dispositivo_id"
    legendas |o--o{ maquinas : "situacao_legenda_id"
    ordens_producao |o--o{ maquinas : "ordem_producao_id"
    calendarios |o--o{ maquinas : "calendario_id"
    maquinas ||--o{ metas_producao_horas : "maquina_id"
    ordens_producao ||--o{ metas_producao_horas : "ordem_producao_id"
    usuarios |o--o{ monitor_apis : "responsavel_id"
    monitor_apis ||--o{ monitor_apis_chaves : "api_id"
    monitor_apis_consumidores |o--o{ monitor_apis_chaves : "consumidor_id"
    usuarios |o--o{ monitor_apis_chaves : "revogada_por_id"
    monitor_apis ||--o{ monitor_apis_endpoints : "api_id"
    usuarios |o--o{ monitor_apis_endpoints : "excluido_por_id"
    usuarios |o--o{ monitor_apis_eventos : "usuario_id"
    monitor_apis ||--o{ monitor_apis_incidentes : "api_id"
    usuarios |o--o{ monitor_apis_incidentes : "reconhecido_por_id"
    usuarios |o--o{ monitor_apis_incidentes : "fechado_por_id"
    usuarios ||--o{ notificacoes_dispensadas : "usuario_id"
    usuarios ||--o{ operadores : "usuario_id"
    calendarios |o--o{ operadores : "calendario_id"
    maquinas ||--o{ operadores_responsaveis : "maquina_id"
    usuarios ||--o{ operadores_responsaveis : "usuario_id"
    usuarios |o--o{ operadores_responsaveis : "definido_por_id"
    usuarios |o--o{ operadores_responsaveis : "encerrado_por_id"
    solicitacoes_servico |o--o{ ordens_servico : "solicitacao_id"
    os_planos_preventiva |o--o{ ordens_servico : "plano_preventiva_id"
    maquinas |o--o{ ordens_servico : "maquina_id"
    os_areas_executantes ||--o{ ordens_servico : "area_executante_id"
    usuarios |o--o{ ordens_servico : "solicitante_id"
    usuarios |o--o{ ordens_servico : "aprovado_por_id"
    os_mantenedores |o--o{ ordens_servico : "responsavel_id"
    usuarios |o--o{ ordens_servico : "aceite_por_id"
    ordens_producao |o--o{ ordens_servico : "ordem_producao_id"
    apontamentos_estado |o--o{ ordens_servico : "apontamento_estado_id"
    ferramentas |o--o{ ordens_servico : "ferramenta_id"
    ti_itens |o--o{ ordens_servico : "item_ti_id"
    os_ativos |o--o{ ordens_servico : "ativo_manutencao_id"
    os_locais |o--o{ ordens_servico : "local_id"
    ferr_ferramentas |o--o{ ordens_servico : "ferramenta_molde_id"
    ordens_servico ||--o{ os_apontamentos_horas : "ordem_servico_id"
    os_mantenedores ||--o{ os_apontamentos_horas : "mantenedor_id"
    os_ordem_componentes |o--o{ os_apontamentos_horas : "ordem_componente_id"
    ferr_lotes |o--o{ os_apontamentos_horas : "ferr_lote_id"
    ordens_servico ||--o{ os_assinaturas : "ordem_servico_id"
    usuarios |o--o{ os_assinaturas : "assinado_por_id"
    usuarios |o--o{ os_assinaturas : "registrado_por_id"
    os_locais |o--o{ os_ativos : "local_id"
    ordens_servico ||--o{ os_checklist : "ordem_servico_id"
    os_planos_itens |o--o{ os_checklist : "plano_item_id"
    usuarios |o--o{ os_checklist : "respondido_por_id"
    maquinas |o--o{ os_componentes : "maquina_id"
    os_escalonamentos ||--o{ os_escalonamento_cientes : "escalonamento_id"
    usuarios ||--o{ os_escalonamento_cientes : "usuario_id"
    solicitacoes_servico |o--o{ os_escalonamentos : "solicitacao_id"
    ordens_servico |o--o{ os_escalonamentos : "ordem_servico_id"
    ordens_servico ||--o{ os_estoque_itens : "ordem_servico_id"
    estoque_produtos ||--o{ os_estoque_itens : "produto_id"
    estoque_movimentacoes |o--o{ os_estoque_itens : "movimento_saida_id"
    estoque_movimentacoes |o--o{ os_estoque_itens : "movimento_devolucao_id"
    usuarios |o--o{ os_estoque_itens : "removido_por_id"
    os_mantenedores |o--o{ os_ferramentas : "mantenedor_id"
    os_ferramentas ||--o{ os_ferramentas_atributos : "ferramenta_id"
    ordens_servico |o--o{ os_historico : "ordem_servico_id"
    solicitacoes_servico |o--o{ os_historico : "solicitacao_id"
    usuarios |o--o{ os_historico : "usuario_id"
    os_interacoes ||--o{ os_interacao_anexos : "interacao_id"
    ordens_servico ||--o{ os_interacoes : "ordem_servico_id"
    usuarios ||--o{ os_interacoes : "usuario_id"
    edificacoes |o--o{ os_locais : "edificacao_id"
    os_mantenedores ||--o{ os_mantenedor_areas : "mantenedor_id"
    os_areas_executantes ||--o{ os_mantenedor_areas : "area_executante_id"
    usuarios |o--o{ os_mantenedores : "usuario_id"
    os_areas_executantes |o--o{ os_mantenedores : "area_executante_id"
    calendarios |o--o{ os_mantenedores : "calendario_id"
    ordens_servico ||--o{ os_materiais : "ordem_servico_id"
    ordens_servico ||--o{ os_ordem_componentes : "ordem_servico_id"
    os_componentes ||--o{ os_ordem_componentes : "componente_id"
    usuarios |o--o{ os_ordem_componentes : "excluido_por_id"
    ordens_servico ||--o{ os_ordem_mantenedores : "ordem_servico_id"
    os_mantenedores ||--o{ os_ordem_mantenedores : "mantenedor_id"
    os_planos_preventiva ||--o{ os_plano_preventiva_responsaveis : "plano_preventiva_id"
    os_mantenedores ||--o{ os_plano_preventiva_responsaveis : "mantenedor_id"
    os_planos_preventiva ||--o{ os_planos_itens : "plano_preventiva_id"
    maquinas |o--o{ os_planos_preventiva : "maquina_id"
    os_areas_executantes ||--o{ os_planos_preventiva : "area_executante_id"
    os_mantenedores |o--o{ os_planos_preventiva : "responsavel_id"
    usuarios |o--o{ os_planos_preventiva : "excluido_por_id"
    solicitacoes_servico ||--o{ os_recusas_aplicativo : "solicitacao_id"
    usuarios ||--o{ os_recusas_aplicativo : "usuario_id"
    maquinas |o--o{ os_sugestoes_descricao : "maquina_id"
    os_locais |o--o{ os_sugestoes_descricao : "local_id"
    maquinas ||--o{ paradas : "maquina_id"
    motivos_parada |o--o{ paradas : "motivo_id"
    solicitacoes_material |o--o{ pedidos_compra : "solicitacao_material_id"
    ordens_servico |o--o{ pedidos_compra : "ordem_servico_id"
    pedidos_compra ||--o{ pedidos_compra_itens : "pedido_compra_id"
    solicitacoes_material_itens |o--o{ pedidos_compra_itens : "solicitacao_material_item_id"
    ordens_producao ||--o{ perdas_op : "ordem_producao_id"
    maquinas |o--o{ perdas_op : "maquina_id"
    usuarios |o--o{ perdas_op : "excluido_por_id"
    usuarios ||--o{ portaria_de_para_usuarios : "usuario_id"
    usuarios |o--o{ portaria_eventos : "usuario_id"
    usuarios |o--o{ portaria_fornecedores : "nome_confirmado_por_id"
    usuarios |o--o{ portaria_frota_desativados : "desativado_por_id"
    usuarios ||--o{ portaria_gestor_veiculos : "usuario_id"
    usuarios |o--o{ portaria_importacoes : "usuario_id"
    portaria_motoristas ||--o{ portaria_motorista_veiculos : "motorista_id"
    usuarios |o--o{ registros_login : "usuario_id"
    rh_aniversariantes_listas ||--o{ rh_aniversariantes : "lista_id"
    usuarios |o--o{ rh_aniversariantes : "usuario_id"
    usuarios |o--o{ sincronizacoes : "usuario_id"
    usuarios |o--o{ site_assuntos_contato : "excluido_por_id"
    site_assuntos_contato |o--o{ site_contatos : "assunto_id"
    usuarios |o--o{ site_contatos : "responsavel_id"
    site_oportunidades |o--o{ site_curriculos : "oportunidade_id"
    usuarios |o--o{ site_curriculos : "responsavel_id"
    usuarios |o--o{ site_destinatarios : "usuario_id"
    usuarios |o--o{ site_eventos : "usuario_id"
    usuarios |o--o{ site_oportunidades : "excluido_por_id"
    usuarios ||--o{ solicitacoes_material : "solicitante_id"
    solicitacoes_material ||--o{ solicitacoes_material_itens : "solicitacao_material_id"
    usuarios |o--o{ solicitacoes_material_itens : "aprovado_por_id"
    usuarios ||--o{ solicitacoes_servico : "solicitante_id"
    maquinas |o--o{ solicitacoes_servico : "maquina_id"
    os_areas_executantes ||--o{ solicitacoes_servico : "area_executante_id"
    usuarios |o--o{ solicitacoes_servico : "analisado_por_id"
    apontamentos_estado |o--o{ solicitacoes_servico : "apontamento_estado_id"
    ordens_producao |o--o{ solicitacoes_servico : "ordem_producao_id"
    ferramentas |o--o{ solicitacoes_servico : "ferramenta_id"
    ti_itens |o--o{ solicitacoes_servico : "item_ti_id"
    os_ativos |o--o{ solicitacoes_servico : "ativo_manutencao_id"
    os_componentes |o--o{ solicitacoes_servico : "componente_id"
    os_locais |o--o{ solicitacoes_servico : "local_id"
    ferr_ferramentas |o--o{ solicitacoes_servico : "ferramenta_molde_id"
    usuarios |o--o{ solicitacoes_servico : "aprovado_projetos_por_id"
    solicitacoes_servico ||--o{ ss_anexos : "solicitacao_id"
    usuarios |o--o{ ss_anexos : "usuario_id"
    usuarios ||--o{ sugestoes : "usuario_id"
    usuarios |o--o{ sugestoes : "respondido_por_id"
    usuarios ||--o{ teams_bot_conversas : "usuario_id"
    usuarios |o--o{ teams_conta : "conectado_por_id"
    teams_gatilhos ||--o{ teams_gatilho_avisos : "gatilho_id"
    usuarios |o--o{ teams_gatilho_avisos : "usuario_id"
    teams_gatilhos ||--o{ teams_gatilho_destinos : "gatilho_id"
    usuarios |o--o{ teams_gatilho_destinos : "usuario_id"
    usuarios |o--o{ teams_mensagens : "usuario_id"
    usuarios |o--o{ teams_mensagens : "enviado_por_id"
    teams_gatilhos |o--o{ teams_mensagens : "gatilho_id"
    ti_tipos |o--o{ ti_descricoes : "tipo_id"
    ti_itens ||--o{ ti_item_atributos : "item_id"
    ti_tipos ||--o{ ti_itens : "tipo_id"
    usuarios |o--o{ ti_itens : "responsavel_id"
    ti_itens |o--o{ ti_itens : "vinculado_item_id"
    ti_descricoes |o--o{ ti_itens : "descricao_id"
    ti_itens ||--o{ ti_licenca_atribuicoes : "licenca_id"
    ti_itens |o--o{ ti_licenca_atribuicoes : "item_id"
    usuarios |o--o{ ti_licenca_atribuicoes : "usuario_id"
    usuarios |o--o{ ti_licenca_atribuicoes : "atribuida_por_id"
    usuarios |o--o{ ti_licenca_atribuicoes : "removida_por_id"
    ti_itens ||--o{ ti_movimentacoes : "item_id"
    usuarios |o--o{ ti_movimentacoes : "usuario_id"
    ti_termos ||--o{ ti_termo_testemunhas : "termo_id"
    usuarios ||--o{ ti_termo_testemunhas : "usuario_id"
    usuarios |o--o{ ti_termo_testemunhas : "registrado_por_id"
    usuarios |o--o{ ti_termo_testemunhas : "definido_por_id"
    ti_itens ||--o{ ti_termos : "item_id"
    usuarios ||--o{ ti_termos : "usuario_id"
    usuarios |o--o{ ti_termos : "gerado_por_id"
    usuarios |o--o{ ti_termos : "registrado_por_id"
    usuarios ||--o{ tokens_aplicativo : "usuario_id"
    usuarios ||--o{ usuario_documentos : "usuario_id"
    usuarios ||--o{ usuario_favoritos : "usuario_id"
    usuarios ||--o{ usuario_perfis : "usuario_id"
    usuarios ||--o{ usuario_permissoes : "usuario_id"
    usuarios |o--o{ versoes_aplicativo : "excluido_por_id"
    centros_custo |o..o{ maquinas : "centro_custo (código)"
    produtos_protheus |o..o{ ordens_producao : "c2_produto (código)"
    centros_custo |o..o{ ordens_producao : "c2_cc (código)"
    ordens_producao |o..o{ movimentos_producao : "op_numero (código)"
    produtos_protheus |o..o{ movimentos_producao : "d3_cod (código)"
    ordens_producao |o..o{ notas_fiscais_op : "op_numero (código)"
    produtos_protheus |o..o{ notas_fiscais_op : "d2_cod (código)"
    produtos_protheus |o..o{ estruturas_produto : "g1_cod (código)"
    produtos_protheus |o..o{ estruturas_produto : "g1_comp (código)"
    produtos_protheus |o..o{ roteiros_operacao : "g2_produto (código)"
    maquinas |o..o{ roteiros_operacao : "g2_ctrab (código)"
    ferramentas |o..o{ roteiros_operacao : "g2_ferram (código)"
    centros_custo |o..o{ os_mantenedores : "centro_custo (código)"
    centros_custo |o..o{ solicitacoes_servico : "centro_custo (código)"
    centros_custo |o..o{ ordens_servico : "centro_custo (código)"
    produtos_protheus |o..o{ os_materiais : "produto_codigo (código)"
```

## Decisões e sugestões de modelagem

<!-- manual:inicio -->
Mantido pelo agente `arquiteto-banco-dados`. Cada item diz se já foi aplicado ou se é só sugestão.

**Convenções em uso**

- Chave primária: `id` `bigint identity` em toda tabela; tabelas de ligação (`grupo_usuario`, `grupo_permissoes`) usam
  chave composta pelas duas colunas.
- Chave estrangeira: `<tabela_no_singular>_id` → `<tabela>.id`, sem exclusão em cascata (cadastros são desativados).
- Índices: toda FK usada em filtro tem índice; dados de produção (`apontamentos`, `apontamentos_estado`, `paradas`) têm
  índice composto `(maquina_id, inicio)`, que é o filtro de todas as telas de produção.
- Tabelas do Protheus (`centros_custo`) mantêm os nomes e tipos da origem (`ctt_*`, `d_e_l_e_t_`, `r_e_c_n_o_`) e a
  chave natural do Protheus como índice único (`ctt_filial`, `ctt_custo`).
- **Decisão (aplicada): `maquinas` é tabela mista com `Compras.SHB`.** Código (`HB_COD`), nome (`HB_NOME`) e centro de
  custo (`HB_CC`) vêm do Protheus só na primeira sincronização; a máquina chega inativa e sem linha (`linha_id` passou a
  aceitar vazio). Guarda `hb_filial`, `r_e_c_n_o_` e `d_e_l_e_t_` de origem (`r_e_c_n_o_` preenchido = veio do
  Protheus). Depois só a exclusão no Protheus altera a máquina (marca `d_e_l_e_t_ = '*'` e desativa). Regras no SQL
  Server: máquina ativa precisa de linha (`ck_maquinas_ativa_com_linha`) e máquina excluída no Protheus não fica ativa
  (`ck_maquinas_ativa_nao_excluida`).

**Sugestões (ainda não aplicadas)**

1. `maquinas.centro_custo` guarda só o código (sem filial e sem FK), como vem em `HB_CC` da SHB. Se a CTT tiver o
   mesmo código em filiais diferentes, a ligação fica ambígua. Sugestão: usar também `maquinas.hb_filial` para achar o
   centro de custo da mesma filial (ou o compartilhado), ou trocar por `centro_custo_id` → `centros_custo.id`.
2. `maquinas.iot1_* .. iot3_*` repete o mesmo trio de colunas três vezes e não se liga a `dispositivos_iot`. Sugestão:
   tabela `maquina_canais_iot` (`maquina_id`, `posicao`, `dispositivo_iot_id`, `canal`, `tipo`) com PK
   (`maquina_id`, `posicao`) — permite mais de 3 canais e FK para o dispositivo.
3. Há dois modelos de parada em paralelo: `paradas` + `motivos_parada` e `apontamentos_estado` + `legendas`. Vale
   decidir qual é o oficial para o cálculo de OEE e migrar o outro, para não haver duas fontes de verdade.
4. `apontamentos_estado` não tem `turno_id`; o turno é deduzido pelo horário. Se o turno puder mudar de horário com o
   tempo, gravar o `turno_id` no apontamento (como em `apontamentos`) preserva o histórico.
<!-- manual:fim -->

## Tabelas

| Tabela | Origem | Chave primária | Colunas | Ligações (FK) |
|---|---|---|---|---|
| [`PORT001`](#PORT001) | Sistema | `ID` | 9 | 0 |
| [`PORT002`](#PORT002) | Sistema | `NOME` | 4 | 0 |
| [`PORT003`](#PORT003) | Sistema | `ID` | 10 | 0 |
| [`PORT004`](#PORT004) | Sistema | `ID` | 7 | 0 |
| [`PORT005`](#PORT005) | Sistema | `ID` | 8 | 0 |
| [`PORT006`](#PORT006) | Sistema | `ID` | 11 | 0 |
| [`PORT007`](#PORT007) | Sistema | `ID` | 17 | 0 |
| [`REP001`](#REP001) | Sistema | `ID_POST` | 8 | 0 |
| [`REP001_`](#REP001_) | Sistema | `—` | 2 | 0 |
| [`REP002`](#REP002) | Sistema | `ID_TAG` | 3 | 0 |
| [`REP003`](#REP003) | Sistema | `ID_CURTIDA` | 4 | 0 |
| [`REP004`](#REP004) | Sistema | `ID_COMENTARIO` | 5 | 0 |
| [`REP005`](#REP005) | Sistema | `ID_VISUALIZACAO` | 4 | 0 |
| [`acessos_auditoria_eventos`](#acessos_auditoria_eventos) | Sistema | `id` | 6 | 1 |
| [`acessos_paginas`](#acessos_paginas) | Sistema | `id` | 6 | 1 |
| [`acessos_revisoes`](#acessos_revisoes) | Sistema | `id` | 8 | 2 |
| [`agendas_sincronizacao`](#agendas_sincronizacao) | Sistema | `id` | 10 | 2 |
| [`apontamentos`](#apontamentos) | Sistema | `id` | 13 | 5 |
| [`apontamentos_estado`](#apontamentos_estado) | Sistema | `id` | 21 | 8 |
| [`assistente_conversas`](#assistente_conversas) | Sistema | `id` | 6 | 1 |
| [`assistente_perguntas`](#assistente_perguntas) | Sistema | `id` | 16 | 2 |
| [`biblioteca_autores`](#biblioteca_autores) | Sistema | `id` | 8 | 2 |
| [`biblioteca_categorias`](#biblioteca_categorias) | Sistema | `id` | 8 | 2 |
| [`biblioteca_configuracao`](#biblioteca_configuracao) | Sistema | `id` | 8 | 2 |
| [`biblioteca_doadores`](#biblioteca_doadores) | Sistema | `id` | 8 | 2 |
| [`biblioteca_editoras`](#biblioteca_editoras) | Sistema | `id` | 8 | 2 |
| [`biblioteca_emprestimos`](#biblioteca_emprestimos) | Sistema | `id` | 21 | 6 |
| [`biblioteca_livros`](#biblioteca_livros) | Sistema | `id` | 26 | 7 |
| [`biblioteca_localizacoes`](#biblioteca_localizacoes) | Sistema | `id` | 8 | 2 |
| [`biblioteca_reservas`](#biblioteca_reservas) | Sistema | `id` | 13 | 6 |
| [`cache`](#cache) | Infra | `key` | 3 | 0 |
| [`cache_locks`](#cache_locks) | Infra | `key` | 3 | 0 |
| [`calendario_dias`](#calendario_dias) | Sistema | `id` | 9 | 3 |
| [`calendarios`](#calendarios) | Sistema | `id` | 11 | 2 |
| [`cardapio_opcoes_light`](#cardapio_opcoes_light) | Sistema | `id` | 13 | 3 |
| [`cardapio_pedidos_light`](#cardapio_pedidos_light) | Sistema | `id` | 9 | 2 |
| [`cardapios`](#cardapios) | Sistema | `id` | 13 | 2 |
| [`centros_custo`](#centros_custo) | Protheus | `id` | 16 | 2 |
| [`clientes`](#clientes) | Protheus | `id` | 22 | 0 |
| [`compras_apelidos`](#compras_apelidos) | Sistema | `id` | 10 | 2 |
| [`compras_aprovadores`](#compras_aprovadores) | Sistema | `id` | 7 | 3 |
| [`compras_pedido_tags`](#compras_pedido_tags) | Sistema | `id` | 10 | 3 |
| [`consumos_materiais`](#consumos_materiais) | Sistema | `id` | 19 | 6 |
| [`consumos_materiais_itens`](#consumos_materiais_itens) | Sistema | `id` | 12 | 1 |
| [`controle_apis`](#controle_apis) | Sistema | `id` | 6 | 1 |
| [`controle_apis_historico`](#controle_apis_historico) | Sistema | `id` | 6 | 1 |
| [`dispositivos_iot`](#dispositivos_iot) | Sistema | `id` | 17 | 3 |
| [`edificacoes`](#edificacoes) | Sistema | `id` | 10 | 3 |
| [`empenhos_op`](#empenhos_op) | Protheus | `id` | 15 | 0 |
| [`entra_sincronizacao_agenda`](#entra_sincronizacao_agenda) | Sistema | `id` | 12 | 2 |
| [`entra_sincronizacao_historico`](#entra_sincronizacao_historico) | Sistema | `id` | 6 | 1 |
| [`entra_sincronizacao_mudancas`](#entra_sincronizacao_mudancas) | Sistema | `id` | 10 | 4 |
| [`entra_sincronizacoes`](#entra_sincronizacoes) | Sistema | `id` | 8 | 1 |
| [`erros_apis`](#erros_apis) | Sistema | `id` | 11 | 1 |
| [`estoque_movimentacoes`](#estoque_movimentacoes) | Sistema | `id` | 10 | 3 |
| [`estoque_produtos`](#estoque_produtos) | Sistema | `id` | 13 | 2 |
| [`estruturas_produto`](#estruturas_produto) | Protheus | `id` | 15 | 0 |
| [`failed_jobs`](#failed_jobs) | Infra | `id` | 7 | 0 |
| [`faltas_produto`](#faltas_produto) | Protheus | `id` | 22 | 0 |
| [`ferr_componente_etapas`](#ferr_componente_etapas) | Sistema | `id` | 6 | 3 |
| [`ferr_componentes`](#ferr_componentes) | Sistema | `id` | 19 | 8 |
| [`ferr_etapas`](#ferr_etapas) | Sistema | `id` | 9 | 2 |
| [`ferr_ferramentas`](#ferr_ferramentas) | Sistema | `id` | 10 | 2 |
| [`ferr_lotes`](#ferr_lotes) | Sistema | `id` | 13 | 4 |
| [`ferramentas`](#ferramentas) | Mista | `id` | 18 | 2 |
| [`filtros_usuarios`](#filtros_usuarios) | Sistema | `id` | 8 | 1 |
| [`fornecedores`](#fornecedores) | Protheus | `id` | 23 | 0 |
| [`grupo_permissoes`](#grupo_permissoes) | Sistema | `grupo_id, permissao` | 2 | 1 |
| [`grupo_usuario`](#grupo_usuario) | Sistema | `grupo_id, usuario_id` | 2 | 2 |
| [`grupos`](#grupos) | Sistema | `id` | 12 | 2 |
| [`grupos_produto`](#grupos_produto) | Protheus | `id` | 6 | 0 |
| [`integra_cegonhas`](#integra_cegonhas) | Sistema | `id` | 12 | 3 |
| [`integra_comentarios`](#integra_comentarios) | Sistema | `id_comentario` | 4 | 1 |
| [`integra_de_para_grupos`](#integra_de_para_grupos) | Sistema | `id` | 9 | 3 |
| [`integra_eventos`](#integra_eventos) | Sistema | `id` | 9 | 1 |
| [`integra_imagens`](#integra_imagens) | Sistema | `id` | 9 | 1 |
| [`integra_importacoes`](#integra_importacoes) | Sistema | `id` | 9 | 1 |
| [`integra_leituras`](#integra_leituras) | Sistema | `id` | 4 | 1 |
| [`integra_postagens`](#integra_postagens) | Sistema | `id_post` | 12 | 3 |
| [`integra_publicos`](#integra_publicos) | Sistema | `id` | 3 | 1 |
| [`integra_tags_desativadas`](#integra_tags_desativadas) | Sistema | `id_tag` | 3 | 1 |
| [`job_batches`](#job_batches) | Infra | `id` | 10 | 0 |
| [`jobs`](#jobs) | Infra | `id` | 7 | 0 |
| [`legendas`](#legendas) | Sistema | `id` | 16 | 3 |
| [`linhas`](#linhas) | Sistema | `id` | 11 | 4 |
| [`maos_de_obra`](#maos_de_obra) | Sistema | `id` | 8 | 2 |
| [`maquinas`](#maquinas) | Mista | `id` | 46 | 9 |
| [`metas_producao`](#metas_producao) | Sistema | `id` | 10 | 0 |
| [`metas_producao_horas`](#metas_producao_horas) | Sistema | `id` | 10 | 2 |
| [`monitor_apis`](#monitor_apis) | Sistema | `id` | 28 | 3 |
| [`monitor_apis_alertas`](#monitor_apis_alertas) | Sistema | `id` | 10 | 0 |
| [`monitor_apis_chaves`](#monitor_apis_chaves) | Sistema | `id` | 16 | 5 |
| [`monitor_apis_consumidores`](#monitor_apis_consumidores) | Sistema | `id` | 11 | 2 |
| [`monitor_apis_endpoints`](#monitor_apis_endpoints) | Sistema | `id` | 19 | 4 |
| [`monitor_apis_eventos`](#monitor_apis_eventos) | Sistema | `id` | 10 | 1 |
| [`monitor_apis_incidentes`](#monitor_apis_incidentes) | Sistema | `id` | 13 | 3 |
| [`monitor_apis_requisicoes`](#monitor_apis_requisicoes) | Sistema | `id` | 10 | 0 |
| [`monitor_apis_verificacoes`](#monitor_apis_verificacoes) | Sistema | `id` | 8 | 0 |
| [`motivos_parada`](#motivos_parada) | Sistema | `id` | 10 | 2 |
| [`movimentos_producao`](#movimentos_producao) | Protheus | `id` | 20 | 0 |
| [`notas_entrada_compra`](#notas_entrada_compra) | Protheus | `id` | 22 | 0 |
| [`notas_fiscais_op`](#notas_fiscais_op) | Protheus | `id` | 20 | 0 |
| [`notificacoes_dispensadas`](#notificacoes_dispensadas) | Sistema | `id` | 5 | 1 |
| [`operadores`](#operadores) | Sistema | `id` | 18 | 4 |
| [`operadores_responsaveis`](#operadores_responsaveis) | Sistema | `id` | 12 | 4 |
| [`ordens_producao`](#ordens_producao) | Protheus | `id` | 32 | 0 |
| [`ordens_servico`](#ordens_servico) | Sistema | `id` | 42 | 17 |
| [`os_apontamentos_horas`](#os_apontamentos_horas) | Sistema | `id` | 14 | 6 |
| [`os_areas_executantes`](#os_areas_executantes) | Sistema | `id` | 14 | 2 |
| [`os_assinaturas`](#os_assinaturas) | Sistema | `id` | 8 | 3 |
| [`os_ativos`](#os_ativos) | Sistema | `id` | 16 | 3 |
| [`os_checklist`](#os_checklist) | Sistema | `id` | 9 | 3 |
| [`os_componentes`](#os_componentes) | Sistema | `id` | 11 | 3 |
| [`os_escalonamento_cientes`](#os_escalonamento_cientes) | Sistema | `id` | 5 | 2 |
| [`os_escalonamentos`](#os_escalonamentos) | Sistema | `id` | 12 | 2 |
| [`os_estoque_itens`](#os_estoque_itens) | Sistema | `id` | 14 | 7 |
| [`os_ferramentas`](#os_ferramentas) | Sistema | `id` | 14 | 3 |
| [`os_ferramentas_atributos`](#os_ferramentas_atributos) | Sistema | `id` | 9 | 3 |
| [`os_historico`](#os_historico) | Sistema | `id` | 9 | 3 |
| [`os_interacao_anexos`](#os_interacao_anexos) | Sistema | `id` | 7 | 1 |
| [`os_interacoes`](#os_interacoes) | Sistema | `id` | 5 | 2 |
| [`os_justificativas_setor`](#os_justificativas_setor) | Sistema | `id` | 9 | 2 |
| [`os_locais`](#os_locais) | Sistema | `id` | 14 | 3 |
| [`os_mantenedor_areas`](#os_mantenedor_areas) | Sistema | `id` | 5 | 3 |
| [`os_mantenedores`](#os_mantenedores) | Sistema | `id` | 20 | 5 |
| [`os_materiais`](#os_materiais) | Sistema | `id` | 14 | 3 |
| [`os_ordem_componentes`](#os_ordem_componentes) | Sistema | `id` | 16 | 5 |
| [`os_ordem_mantenedores`](#os_ordem_mantenedores) | Sistema | `id` | 5 | 3 |
| [`os_plano_preventiva_responsaveis`](#os_plano_preventiva_responsaveis) | Sistema | `id` | 6 | 3 |
| [`os_planos_itens`](#os_planos_itens) | Sistema | `id` | 9 | 3 |
| [`os_planos_preventiva`](#os_planos_preventiva) | Sistema | `id` | 22 | 6 |
| [`os_recusas_aplicativo`](#os_recusas_aplicativo) | Sistema | `id` | 4 | 2 |
| [`os_sugestoes_descricao`](#os_sugestoes_descricao) | Sistema | `id` | 10 | 4 |
| [`paradas`](#paradas) | Sistema | `id` | 10 | 4 |
| [`pedidos_compra`](#pedidos_compra) | Sistema | `id` | 22 | 4 |
| [`pedidos_compra_aprovacoes`](#pedidos_compra_aprovacoes) | Sistema | `id` | 18 | 0 |
| [`pedidos_compra_itens`](#pedidos_compra_itens) | Sistema | `id` | 17 | 4 |
| [`pedidos_compra_protheus`](#pedidos_compra_protheus) | Protheus | `id` | 38 | 0 |
| [`pedidos_venda`](#pedidos_venda) | Protheus | `id` | 47 | 0 |
| [`pedidos_venda_etapas`](#pedidos_venda_etapas) | Sistema | `id` | 25 | 0 |
| [`pedidos_venda_etapas_vistas`](#pedidos_venda_etapas_vistas) | Sistema | `id` | 7 | 0 |
| [`pedidos_venda_liberacoes`](#pedidos_venda_liberacoes) | Sistema | `id` | 20 | 0 |
| [`pedidos_venda_movimento_dia`](#pedidos_venda_movimento_dia) | Sistema | `id` | 7 | 0 |
| [`pedidos_venda_notas`](#pedidos_venda_notas) | Sistema | `id` | 14 | 0 |
| [`pedidos_venda_partes`](#pedidos_venda_partes) | Sistema | `id` | 9 | 0 |
| [`pedidos_venda_produtividade`](#pedidos_venda_produtividade) | Sistema | `id` | 11 | 0 |
| [`pedidos_venda_tempos`](#pedidos_venda_tempos) | Sistema | `id` | 9 | 0 |
| [`pedidos_venda_volumes`](#pedidos_venda_volumes) | Sistema | `id` | 18 | 0 |
| [`pedidos_venda_wms`](#pedidos_venda_wms) | Sistema | `id` | 28 | 0 |
| [`perdas_op`](#perdas_op) | Sistema | `id` | 17 | 5 |
| [`plantas`](#plantas) | Sistema | `id` | 9 | 2 |
| [`portaria_de_para_usuarios`](#portaria_de_para_usuarios) | Sistema | `id` | 8 | 3 |
| [`portaria_eventos`](#portaria_eventos) | Sistema | `id` | 8 | 1 |
| [`portaria_fornecedores`](#portaria_fornecedores) | Sistema | `id` | 10 | 3 |
| [`portaria_frota_desativados`](#portaria_frota_desativados) | Sistema | `veiculo_id` | 3 | 1 |
| [`portaria_gestor_veiculos`](#portaria_gestor_veiculos) | Sistema | `id` | 11 | 3 |
| [`portaria_importacoes`](#portaria_importacoes) | Sistema | `id` | 9 | 1 |
| [`portaria_motorista_veiculos`](#portaria_motorista_veiculos) | Sistema | `id` | 10 | 3 |
| [`portaria_motoristas`](#portaria_motoristas) | Sistema | `id` | 11 | 2 |
| [`portaria_nota_visitas`](#portaria_nota_visitas) | Sistema | `id` | 4 | 0 |
| [`portaria_notas_em_maos`](#portaria_notas_em_maos) | Sistema | `nota_id` | 3 | 1 |
| [`produtos`](#produtos) | Sistema | `id` | 8 | 2 |
| [`produtos_protheus`](#produtos_protheus) | Protheus | `id` | 16 | 0 |
| [`registros_login`](#registros_login) | Sistema | `id` | 9 | 1 |
| [`regras_etapa_pedido`](#regras_etapa_pedido) | Sistema | `id` | 11 | 2 |
| [`rh_aniversariantes`](#rh_aniversariantes) | Sistema | `id` | 12 | 4 |
| [`rh_aniversariantes_listas`](#rh_aniversariantes_listas) | Sistema | `id` | 9 | 2 |
| [`rh_aniversarios_postagens`](#rh_aniversarios_postagens) | Sistema | `id` | 5 | 0 |
| [`roteiros_operacao`](#roteiros_operacao) | Protheus | `id` | 17 | 0 |
| [`sessions`](#sessions) | Infra | `id` | 6 | 0 |
| [`sincronizacoes`](#sincronizacoes) | Sistema | `id` | 16 | 1 |
| [`sincronizacoes_completas`](#sincronizacoes_completas) | Sistema | `chave` | 2 | 0 |
| [`site_assuntos_contato`](#site_assuntos_contato) | Sistema | `id` | 11 | 3 |
| [`site_contatos`](#site_contatos) | Sistema | `id` | 21 | 3 |
| [`site_curriculos`](#site_curriculos) | Sistema | `id` | 25 | 3 |
| [`site_destinatarios`](#site_destinatarios) | Sistema | `id` | 6 | 1 |
| [`site_eventos`](#site_eventos) | Sistema | `id` | 7 | 1 |
| [`site_oportunidades`](#site_oportunidades) | Sistema | `id` | 18 | 3 |
| [`smtp_configuracao`](#smtp_configuracao) | Sistema | `id` | 18 | 2 |
| [`solicitacoes_material`](#solicitacoes_material) | Sistema | `id` | 9 | 3 |
| [`solicitacoes_material_itens`](#solicitacoes_material_itens) | Sistema | `id` | 18 | 4 |
| [`solicitacoes_servico`](#solicitacoes_servico) | Sistema | `id` | 35 | 15 |
| [`ss_anexos`](#ss_anexos) | Sistema | `id` | 8 | 2 |
| [`sugestoes`](#sugestoes) | Sistema | `id` | 18 | 4 |
| [`teams_bot_conversas`](#teams_bot_conversas) | Sistema | `id` | 6 | 1 |
| [`teams_conta`](#teams_conta) | Sistema | `id` | 14 | 1 |
| [`teams_faltas_estado`](#teams_faltas_estado) | Sistema | `falta_id` | 8 | 0 |
| [`teams_gatilho_avisos`](#teams_gatilho_avisos) | Sistema | `id` | 12 | 2 |
| [`teams_gatilho_destinos`](#teams_gatilho_destinos) | Sistema | `id` | 7 | 2 |
| [`teams_gatilhos`](#teams_gatilhos) | Sistema | `id` | 9 | 1 |
| [`teams_mensagens`](#teams_mensagens) | Sistema | `id` | 14 | 3 |
| [`ti_descricoes`](#ti_descricoes) | Sistema | `id` | 9 | 3 |
| [`ti_item_atributos`](#ti_item_atributos) | Sistema | `id` | 7 | 1 |
| [`ti_itens`](#ti_itens) | Sistema | `id` | 37 | 6 |
| [`ti_licenca_atribuicoes`](#ti_licenca_atribuicoes) | Sistema | `id` | 9 | 5 |
| [`ti_movimentacoes`](#ti_movimentacoes) | Sistema | `id` | 8 | 2 |
| [`ti_termo_testemunhas`](#ti_termo_testemunhas) | Sistema | `id` | 13 | 4 |
| [`ti_termos`](#ti_termos) | Sistema | `id` | 16 | 4 |
| [`ti_tipos`](#ti_tipos) | Sistema | `id` | 9 | 2 |
| [`tipos_operacao_pedido`](#tipos_operacao_pedido) | Sistema | `id` | 8 | 2 |
| [`titulos_pagar_compra`](#titulos_pagar_compra) | Sistema | `id` | 19 | 0 |
| [`tokens_aplicativo`](#tokens_aplicativo) | Sistema | `id` | 8 | 1 |
| [`turnos`](#turnos) | Sistema | `id` | 9 | 2 |
| [`uso_apis`](#uso_apis) | Sistema | `id` | 9 | 0 |
| [`usuario_documentos`](#usuario_documentos) | Sistema | `id` | 10 | 3 |
| [`usuario_favoritos`](#usuario_favoritos) | Sistema | `id` | 5 | 1 |
| [`usuario_perfis`](#usuario_perfis) | Sistema | `id` | 5 | 2 |
| [`usuario_permissoes`](#usuario_permissoes) | Sistema | `usuario_id, permissao` | 4 | 2 |
| [`usuarios`](#usuarios) | Sistema | `id` | 36 | 0 |
| [`usuarios_protheus`](#usuarios_protheus) | Sistema | `id` | 7 | 0 |
| [`versoes_aplicativo`](#versoes_aplicativo) | Sistema | `id` | 16 | 3 |

### PORT001

**Origem:** Sistema OEE · **Chave primária:** `ID`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `ID` | `int` | não |  | PK (identity) |
| `RG` | `varchar(50)` | sim |  |  |
| `NOME` | `varchar(50)` | sim |  |  |
| `ID_EMPRESA` | `int` | sim |  |  |
| `FOTO` | `varchar(max)` | sim |  |  |
| `TELEFONE` | `varchar(50)` | sim |  |  |
| `EMAIL` | `varchar(50)` | sim |  |  |
| `RESP` | `int` | sim |  |  |
| `DT_ULT_ATUIALIZAO` | `datetime` | sim |  |  |

### PORT002

**Origem:** Sistema OEE · **Chave primária:** `NOME`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `ID` | `int` | não |  |  |
| `NOME` | `varchar(50)` | não |  | PK |
| `RESP` | `int` | sim |  |  |
| `DT_ULT_ALT` | `datetime` | sim |  |  |

### PORT003

**Origem:** Sistema OEE · **Chave primária:** `ID`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `ID` | `int` | não |  | PK (identity) |
| `ID_VISITANTE` | `int` | sim |  |  |
| `ID_EMPRESA` | `int` | sim |  |  |
| `ID_RESPONSAVEL` | `int` | sim |  |  |
| `DT_IN` | `datetime` | sim |  |  |
| `DT_OUT` | `datetime` | sim |  |  |
| `STATUS` | `int` | sim |  |  |
| `RESPONSAVEL` | `int` | sim |  |  |
| `DT_ULT_ALTERACAO` | `datetime` | sim |  |  |
| `MOTIVO` | `varchar(50)` | sim |  |  |

### PORT004

**Origem:** Sistema OEE · **Chave primária:** `ID`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `ID` | `int` | não |  | PK (identity) |
| `NOME` | `varchar(50)` | não |  |  |
| `PLACA` | `varchar(50)` | sim |  |  |
| `STATUS` | `int` | não |  |  |
| `RESPONSAVEL` | `int` | sim |  |  |
| `DT_ULT_ALT` | `datetime` | sim |  |  |
| `FOTO` | `varchar(max)` | sim |  |  |

### PORT005

**Origem:** Sistema OEE · **Chave primária:** `ID`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `ID` | `int` | não |  | PK (identity) |
| `ID_VEICULO` | `int` | não |  |  |
| `ID_FUNCIONARIO` | `int` | não |  |  |
| `DT_OUT` | `datetime` | sim |  |  |
| `DT_IN` | `datetime` | sim |  |  |
| `STATUS` | `int` | sim |  |  |
| `RESPONSAVEL` | `int` | sim |  |  |
| `DT_ULT_ALTERACAO` | `datetime` | sim |  |  |

### PORT006

**Origem:** Sistema OEE · **Chave primária:** `ID`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `ID` | `int` | não |  | PK (identity) |
| `ID_FUNC` | `int` | não |  |  |
| `VEICULO_IN` | `varchar(50)` | sim |  |  |
| `PLACA_IN` | `varchar(50)` | sim |  |  |
| `DT_IN` | `datetime` | sim |  |  |
| `VEICULO_OUT` | `varchar(50)` | sim |  |  |
| `PLACA_OUT` | `varchar(50)` | sim |  |  |
| `DT_OUT` | `datetime` | sim |  |  |
| `RESPONSAVEL` | `int` | sim |  |  |
| `DT_ULT_ALT` | `datetime` | sim |  |  |
| `STATUS` | `int` | sim |  |  |

**Índices:** `GESTOR_ENTRADA_DUP` único (ID_FUNC, DT_IN)

### PORT007

**Origem:** Sistema OEE · **Chave primária:** `ID`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `ID` | `int` | não |  | PK (identity) |
| `DATA_IN` | `datetime` | sim |  |  |
| `USER_IN` | `int` | sim |  |  |
| `DATA_OUT` | `datetime` | sim |  |  |
| `USER_ALT` | `int` | sim |  |  |
| `RG_MOTO` | `varchar(50)` | sim |  |  |
| `NOME_MOTORISTA` | `varchar(50)` | sim |  |  |
| `VEICULO` | `varchar(50)` | sim |  |  |
| `PLACA_VEICULO` | `varchar(50)` | sim |  |  |
| `FORNECEDOR` | `varchar(50)` | sim |  |  |
| `RESPONSAVEL` | `varchar(50)` | sim |  |  |
| `NR_NF` | `numeric(10,0)` | sim |  |  |
| `CHAVE_NFE` | `varchar(150)` | sim |  |  |
| `MATERIAL_DEVOLVIDO` | `nchar(10)` | sim |  |  |
| `STATUS` | `int` | sim |  |  |
| `CNPJ` | `nvarchar(50)` | sim |  |  |
| `CD_FORNECEDOR` | `int` | sim |  |  |

### REP001

**Origem:** Sistema OEE · **Chave primária:** `ID_POST`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `ID_POST` | `int` | não |  | PK (identity) |
| `AUTOR` | `int` | sim |  |  |
| `MENSAGEM` | `nvarchar(max)` | sim |  |  |
| `TAG` | `int` | sim |  |  |
| `ID_GRUPO` | `nvarchar(max)` | sim |  |  |
| `STATUS` | `int` | sim |  |  |
| `DT_POST` | `datetime` | sim |  |  |
| `DT_DESTAQUE` | `datetime` | sim |  |  |

**Índices:** `IX_REP001_STATUS_DESTAQUE` (STATUS, DT_DESTAQUE) · `IX_REP001_AUTOR` (AUTOR)

### REP001_

**Origem:** Sistema OEE · **Chave primária:** `—`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `ID_POST` | `int` | não |  |  |
| `ID_GRUPO` | `int` | não |  |  |

**Índices:** `IX_REP001__POST` (ID_POST, ID_GRUPO)

### REP002

**Origem:** Sistema OEE · **Chave primária:** `ID_TAG`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `ID_TAG` | `int` | não |  | PK (identity) |
| `NOME_TAG` | `nvarchar(255)` | sim |  |  |
| `DN_USUARIO` | `int` | sim |  |  |

### REP003

**Origem:** Sistema OEE · **Chave primária:** `ID_CURTIDA`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `ID_CURTIDA` | `int` | não |  | PK (identity) |
| `ID_POST` | `int` | sim |  |  |
| `ID_FUNC` | `int` | sim |  |  |
| `DT_CURTIU` | `datetime` | sim |  |  |

**Índices:** `IX_REP003_POST_FUNC` (ID_POST, ID_FUNC) · `IX_REP003_DATA` (DT_CURTIU)

### REP004

**Origem:** Sistema OEE · **Chave primária:** `ID_COMENTARIO`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `ID_COMENTARIO` | `int` | não |  | PK (identity) |
| `ID_POST` | `int` | sim |  |  |
| `ID_FUNC` | `int` | sim |  |  |
| `DN_COMENTARIO` | `nvarchar(max)` | sim |  |  |
| `DT_COMENTARIO` | `datetime` | sim |  |  |

**Índices:** `IX_REP004_POST` (ID_POST, DT_COMENTARIO) · `IX_REP004_FUNC_POST` (ID_FUNC, ID_POST) · `IX_REP004_DATA` (DT_COMENTARIO)

### REP005

**Origem:** Sistema OEE · **Chave primária:** `ID_VISUALIZACAO`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `ID_VISUALIZACAO` | `int` | não |  | PK (identity) |
| `ID_POST` | `int` | sim |  |  |
| `ID_FUNC` | `int` | sim |  |  |
| `DT_VISUALIZACAO` | `datetime` | sim |  |  |

**Índices:** `IX_REP005_POST_FUNC` (ID_POST, ID_FUNC) · `IX_REP005_FUNC_POST` (ID_FUNC, ID_POST)

### acessos_auditoria_eventos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `usuario_id` | `bigint` | não |  | FK → `usuarios.id` |
| `data_hora` | `datetime` | não |  |  |
| `acao` | `nvarchar(30)` | não |  |  |
| `detalhe` | `nvarchar(500)` | sim |  |  |
| `ip` | `nvarchar(45)` | sim |  |  |

**Índices:** `acessos_auditoria_eventos_data_hora_index` (data_hora)

### acessos_paginas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `usuario_id` | `bigint` | não |  | FK → `usuarios.id` |
| `data_hora` | `datetime` | não |  |  |
| `rota` | `nvarchar(120)` | sim |  |  |
| `caminho` | `nvarchar(300)` | não |  |  |
| `ip` | `nvarchar(45)` | sim |  |  |

**Índices:** `acessos_paginas_data_hora_index` (data_hora) · `acessos_paginas_usuario_id_data_hora_index` (usuario_id, data_hora)

### acessos_revisoes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `usuario_id` | `bigint` | não |  | FK → `usuarios.id` |
| `revisado_em` | `datetime` | não |  |  |
| `revisado_por_id` | `bigint` | não |  | FK → `usuarios.id` |
| `resultado` | `nvarchar(20)` | não |  |  |
| `observacao` | `nvarchar(500)` | sim |  |  |
| `impressao` | `nvarchar(64)` | não |  |  |
| `concessoes` | `nvarchar(max)` | sim |  |  |

**Índices:** `acessos_revisoes_usuario_id_revisado_em_index` (usuario_id, revisado_em)

### agendas_sincronizacao

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `chave` | `nvarchar(40)` | não |  |  |
| `ativo` | `bit` | não | `'0'` |  |
| `intervalo_minutos` | `int` | não | `'60'` |  |
| `inicio` | `nchar(5)` | não | `'00:00'` |  |
| `ultimo_horario` | `datetime` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `agendas_sincronizacao_chave_unique` único (chave)

### apontamentos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `maquina_id` | `bigint` | não |  | FK → `maquinas.id` |
| `turno_id` | `bigint` | sim |  | FK → `turnos.id` |
| `produto_id` | `bigint` | sim |  | FK → `produtos.id` |
| `inicio` | `datetime` | não |  |  |
| `fim` | `datetime` | não |  |  |
| `ciclo_ideal_s` | `float(53)` | não |  |  |
| `total_produzido` | `int` | não |  |  |
| `pecas_boas` | `int` | não |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `apontamentos_maquina_id_inicio_index` (maquina_id, inicio)

**Regras (CHECK, só no SQL Server):** `ck_apontamentos_periodo`: `fim > inicio` · `ck_apontamentos_pecas`: `pecas_boas >= 0 AND pecas_boas <= total_produzido`

### apontamentos_estado

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `maquina_id` | `bigint` | não |  | FK → `maquinas.id` |
| `legenda_id` | `bigint` | não |  | FK → `legendas.id` |
| `inicio` | `datetime` | não |  |  |
| `fim` | `datetime` | sim |  |  |
| `referencia` | `nvarchar(40)` | sim |  |  |
| `observacao` | `nvarchar(500)` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `ordem_producao_id` | `bigint` | sim |  | FK → `ordens_producao.id` |
| `ciclo_medio` | `smallint` | sim |  |  |
| `iot_dispositivo_id` | `bigint` | sim |  | FK → `dispositivos_iot.id` |
| `iot_canal` | `nvarchar(20)` | sim |  |  |
| `solicitacao_vinculada_id` | `bigint` | sim |  | FK → `solicitacoes_servico.id` |
| `ciclos` | `int` | sim |  |  |
| `cavidades` | `smallint` | sim |  |  |
| `pecas` | `int` | sim |  |  |
| `ciclo_medio_ms` | `int` | sim |  |  |
| `operador_responsavel_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `apontamentos_estado_maquina_id_inicio_index` (maquina_id, inicio) · `apontamentos_estado_ordem_producao_id_index` (ordem_producao_id) · `ix_apontamentos_estado_inicio` (inicio) · `ix_apontamentos_estado_legenda_inicio` (legenda_id, inicio)

**Regras (CHECK, só no SQL Server):** `ck_apontamentos_estado_periodo`: `fim IS NULL OR fim > inicio` · `ck_apontamentos_estado_ciclo_medio`: `ciclo_medio IS NULL OR (ciclo_medio >= 0 AND ciclo_medio <= 999)` · `ck_apontamentos_estado_ciclo_medio_ms`: `ciclo_medio_ms IS NULL OR ciclo_medio_ms >= 0`

### assistente_conversas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `usuario_id` | `bigint` | não |  | FK → `usuarios.id` |
| `titulo` | `nvarchar(120)` | sim |  |  |
| `mensagens` | `nvarchar(max)` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `atualizado_em` | `datetime` | sim |  |  |

**Índices:** `assistente_conversas_usuario_id_atualizado_em_index` (usuario_id, atualizado_em)

### assistente_perguntas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `conversa_id` | `bigint` | não |  | FK → `assistente_conversas.id` |
| `usuario_id` | `bigint` | não |  | FK → `usuarios.id` |
| `pergunta` | `nvarchar(2000)` | não |  |  |
| `posicao` | `int` | não | `'0'` |  |
| `situacao` | `nvarchar(12)` | não | `'pendente'` |  |
| `etapas` | `smallint` | não | `'0'` |  |
| `ferramentas` | `nvarchar(1000)` | sim |  |  |
| `modelo` | `nvarchar(60)` | sim |  |  |
| `tokens_entrada` | `int` | não | `'0'` |  |
| `tokens_saida` | `int` | não | `'0'` |  |
| `tokens_cache_leitura` | `int` | não | `'0'` |  |
| `tokens_cache_escrita` | `int` | não | `'0'` |  |
| `erro` | `nvarchar(1000)` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `concluida_em` | `datetime` | sim |  |  |

**Índices:** `assistente_perguntas_usuario_id_criado_em_index` (usuario_id, criado_em)

### biblioteca_autores

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `nome` | `nvarchar(200)` | não |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `intranet_id` | `int` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `biblioteca_autores_nome_index` (nome) · `biblioteca_autores_intranet_id_index` (intranet_id)

### biblioteca_categorias

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `nome` | `nvarchar(200)` | não |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `intranet_id` | `int` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `biblioteca_categorias_nome_index` (nome) · `biblioteca_categorias_intranet_id_index` (intranet_id)

### biblioteca_configuracao

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `aviso_atrasos_ativo` | `bit` | não | `'1'` |  |
| `aviso_atrasos_enviado_em` | `datetime` | sim |  |  |
| `aviso_atrasos_resultado` | `nvarchar(500)` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

### biblioteca_doadores

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `nome` | `nvarchar(200)` | não |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `intranet_id` | `int` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `biblioteca_doadores_nome_index` (nome) · `biblioteca_doadores_intranet_id_index` (intranet_id)

### biblioteca_editoras

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `nome` | `nvarchar(200)` | não |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `intranet_id` | `int` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `biblioteca_editoras_nome_index` (nome) · `biblioteca_editoras_intranet_id_index` (intranet_id)

### biblioteca_emprestimos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `livro_id` | `bigint` | não |  | FK → `biblioteca_livros.id` |
| `usuario_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `intranet_cd_func` | `int` | sim |  |  |
| `intranet_id` | `int` | sim |  |  |
| `saida_em` | `datetime` | não |  |  |
| `devolucao_prevista` | `date` | não |  |  |
| `prorrogacoes` | `tinyint` | não | `'0'` |  |
| `devolvido_em` | `datetime` | sim |  |  |
| `dias_atraso` | `int` | não | `'0'` |  |
| `dias_abonados` | `int` | não | `'0'` |  |
| `multa` | `decimal(8,` | sim | `'0'` |  |
| `observacao` | `nvarchar(500)` | sim |  |  |
| `observacao_devolucao` | `nvarchar(500)` | sim |  |  |
| `bibliotecaria` | `nvarchar(120)` | sim |  |  |
| `emprestado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `devolvido_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `biblioteca_emprestimos_livro_id_devolvido_em_index` (livro_id, devolvido_em) · `biblioteca_emprestimos_usuario_id_devolvido_em_index` (usuario_id, devolvido_em) · `biblioteca_emprestimos_intranet_id_index` (intranet_id)

### biblioteca_livros

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `codigo` | `int` | não |  |  |
| `titulo` | `nvarchar(300)` | não |  |  |
| `subtitulo` | `nvarchar(300)` | sim |  |  |
| `autor_id` | `bigint` | sim |  | FK → `biblioteca_autores.id` |
| `editora_id` | `bigint` | sim |  | FK → `biblioteca_editoras.id` |
| `categoria_id` | `bigint` | sim |  | FK → `biblioteca_categorias.id` |
| `localizacao_id` | `bigint` | sim |  | FK → `biblioteca_localizacoes.id` |
| `doador_id` | `bigint` | sim |  | FK → `biblioteca_doadores.id` |
| `isbn` | `nvarchar(20)` | sim |  |  |
| `ano` | `smallint` | sim |  |  |
| `paginas` | `smallint` | sim |  |  |
| `sinopse` | `nvarchar(max)` | sim |  |  |
| `capa` | `nvarchar(300)` | sim |  |  |
| `capa_origem` | `nvarchar(20)` | sim |  |  |
| `capa_buscada_em` | `datetime` | sim |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `motivo_indisponivel` | `nvarchar(200)` | sim |  |  |
| `situacao_intranet` | `nvarchar(50)` | sim |  |  |
| `origem` | `nvarchar(20)` | não | `'portal'` |  |
| `id_post` | `bigint` | sim |  |  |
| `cadastrado_em` | `datetime` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `biblioteca_livros_codigo_unique` único (codigo) · `biblioteca_livros_titulo_index` (titulo) · `biblioteca_livros_isbn_index` (isbn)

### biblioteca_localizacoes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `nome` | `nvarchar(200)` | não |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `intranet_id` | `int` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `biblioteca_localizacoes_nome_index` (nome) · `biblioteca_localizacoes_intranet_id_index` (intranet_id)

### biblioteca_reservas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `livro_id` | `bigint` | não |  | FK → `biblioteca_livros.id` |
| `usuario_id` | `bigint` | não |  | FK → `usuarios.id` |
| `situacao` | `nvarchar(20)` | não | `'aguardando'` |  |
| `observacao` | `nvarchar(300)` | sim |  |  |
| `atendida_em` | `datetime` | sim |  |  |
| `emprestimo_id` | `bigint` | sim |  | FK → `biblioteca_emprestimos.id` |
| `cancelada_em` | `datetime` | sim |  |  |
| `cancelada_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `biblioteca_reservas_livro_id_situacao_index` (livro_id, situacao) · `biblioteca_reservas_usuario_id_situacao_index` (usuario_id, situacao)

### cache

**Origem:** Infraestrutura do Laravel · **Chave primária:** `key`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `key` | `nvarchar(255)` | não |  | PK |
| `value` | `nvarchar(max)` | não |  |  |
| `expiration` | `bigint` | não |  |  |

**Índices:** `cache_expiration_index` (expiration)

### cache_locks

**Origem:** Infraestrutura do Laravel · **Chave primária:** `key`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `key` | `nvarchar(255)` | não |  | PK |
| `owner` | `nvarchar(255)` | não |  |  |
| `expiration` | `bigint` | não |  |  |

**Índices:** `cache_locks_expiration_index` (expiration)

### calendario_dias

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `calendario_id` | `bigint` | não |  | FK → `calendarios.id` |
| `data` | `date` | não |  |  |
| `tipo` | `nvarchar(12)` | não |  |  |
| `descricao` | `nvarchar(120)` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `calendario_dias_calendario_id_data_unique` único (calendario_id, data)

**Regras (CHECK, só no SQL Server):** `ck_calendario_dias_tipo`: `tipo IN ('feriado', 'ponte', 'folga', 'compensacao', 'util', 'hora_extra')`

### calendarios

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `unidade` | `nvarchar(20)` | não | `'manutencao'` |  |
| `nome` | `nvarchar(80)` | não |  |  |
| `ano` | `smallint` | não |  |  |
| `descricao` | `nvarchar(300)` | sim |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `dias_semana` | `nvarchar(7)` | não | `'12345'` |  |

**Índices:** `calendarios_unidade_nome_ano_unique` único (unidade, nome, ano) · `calendarios_unidade_ano_index` (unidade, ano)

**Regras (CHECK, só no SQL Server):** `ck_calendarios_unidade`: `unidade IN ('manutencao', 'tecnologia', 'ferramentaria', 'ambos')`

### cardapio_opcoes_light

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `nome` | `nvarchar(100)` | não |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `ordem` | `int` | não | `'0'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `dias_semana` | `nvarchar(20)` | sim |  |  |
| `excluido_em` | `datetime` | sim |  |  |
| `excluido_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `premium` | `bit` | não | `'0'` |  |
| `hora_limite` | `nvarchar(5)` | sim |  |  |

### cardapio_pedidos_light

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `dia` | `date` | não |  |  |
| `usuario_id` | `bigint` | não |  | FK → `usuarios.id` |
| `opcao_id` | `bigint` | não |  | FK → `cardapio_opcoes_light.id` |
| `observacao` | `nvarchar(200)` | sim |  |  |
| `cancelado_em` | `datetime` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `atualizado_em` | `datetime` | sim |  |  |
| `hora_refeicao` | `nvarchar(5)` | sim |  |  |

**Índices:** `cardapio_pedidos_light_dia_usuario_id_unique` único (dia, usuario_id)

### cardapios

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `semana_inicio` | `date` | não |  |  |
| `semana_fim` | `date` | não |  |  |
| `arquivo` | `nvarchar(300)` | não |  |  |
| `tipo` | `nvarchar(50)` | não |  |  |
| `tamanho` | `int` | não | `'0'` |  |
| `nome_original` | `nvarchar(200)` | sim |  |  |
| `observacao` | `nvarchar(500)` | sim |  |  |
| `id_post` | `bigint` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `cardapios_semana_inicio_index` (semana_inicio) · `cardapios_id_post_index` (id_post)

### centros_custo

**Origem:** Protheus — sincronizada de `Compras.CTT` · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `ctt_filial` | `nchar(8)` | não | `''` |  |
| `ctt_custo` | `nvarchar(20)` | não |  |  |
| `ctt_desc01` | `nvarchar(40)` | não |  |  |
| `ctt_classe` | `nchar(1)` | não | `'2'` |  |
| `ctt_bloq` | `nchar(1)` | não | `'2'` |  |
| `ctt_ccsup` | `nvarchar(20)` | não | `''` |  |
| `ctt_dtexis` | `nchar(8)` | não | `''` |  |
| `ctt_dtexsf` | `nchar(8)` | não | `''` |  |
| `d_e_l_e_t_` | `nchar(1)` | não | `' '` |  |
| `r_e_c_n_o_` | `int` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `unidade` | `nvarchar(20)` | não | `'manutencao'` |  |

**Índices:** `centros_custo_ctt_filial_ctt_custo_unique` único (ctt_filial, ctt_custo) · `centros_custo_ctt_custo_index` (ctt_custo) · `centros_custo_unidade_index` (unidade)

**Regras (CHECK, só no SQL Server):** `ck_centros_custo_classe`: `ctt_classe IN ('1', '2')` · `ck_centros_custo_bloq`: `ctt_bloq IN ('1', '2')` · `ck_centros_custo_unidade`: `unidade IN ('manutencao', 'tecnologia', 'ferramentaria', 'ambos')`

### clientes

**Origem:** Protheus — sincronizada de `[ALUMBRAPRD].[CMT8F4_145045_PR_PD].[dbo].[SA1010]` (procedure `dbo.sp_sincronizar_clientes`) · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `a1_filial` | `nvarchar(8)` | não | `''` |  |
| `a1_cod` | `nvarchar(10)` | não | `''` |  |
| `a1_loja` | `nvarchar(4)` | não | `''` |  |
| `a1_nome` | `nvarchar(60)` | não | `''` |  |
| `a1_nreduz` | `nvarchar(40)` | não | `''` |  |
| `a1_pessoa` | `nchar(1)` | não | `''` |  |
| `a1_tipo` | `nchar(1)` | não | `''` |  |
| `a1_cgc` | `nvarchar(20)` | não | `''` |  |
| `a1_inscr` | `nvarchar(20)` | não | `''` |  |
| `a1_end` | `nvarchar(80)` | não | `''` |  |
| `a1_bairro` | `nvarchar(40)` | não | `''` |  |
| `a1_mun` | `nvarchar(60)` | não | `''` |  |
| `a1_est` | `nchar(2)` | não | `''` |  |
| `a1_cep` | `nvarchar(10)` | não | `''` |  |
| `a1_ddd` | `nvarchar(5)` | não | `''` |  |
| `a1_tel` | `nvarchar(30)` | não | `''` |  |
| `a1_email` | `nvarchar(255)` | não | `''` |  |
| `a1_vend` | `nvarchar(10)` | não | `''` |  |
| `a1_msblql` | `nchar(1)` | não | `''` |  |
| `r_e_c_n_o_` | `int` | não |  |  |
| `sincronizado_em` | `datetime` | sim |  |  |

**Índices:** `clientes_r_e_c_n_o__unique` único (r_e_c_n_o_) · `clientes_a1_cod_a1_loja_index` (a1_cod, a1_loja) · `clientes_a1_nome_index` (a1_nome)

### compras_apelidos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `fornecedor_cod` | `nvarchar(10)` | não |  |  |
| `fornecedor_loja` | `nvarchar(4)` | não |  |  |
| `produto` | `nvarchar(30)` | não |  |  |
| `apelido` | `nvarchar(80)` | não |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `compras_apelidos_fornecedor_cod_fornecedor_loja_produto_unique` único (fornecedor_cod, fornecedor_loja, produto) · `compras_apelidos_produto_index` (produto)

### compras_aprovadores

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `aprovador_cod` | `nvarchar(10)` | não |  |  |
| `usuario_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `compras_aprovadores_aprovador_cod_unique` único (aprovador_cod)

### compras_pedido_tags

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `c7_filial` | `nvarchar(8)` | não |  |  |
| `c7_num` | `nvarchar(10)` | não |  |  |
| `tag` | `nvarchar(40)` | não |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `removido_em` | `datetime` | sim |  |  |
| `removido_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `compras_pedido_tags_c7_num_c7_filial_index` (c7_num, c7_filial) · `compras_pedido_tags_tag_index` (tag)

### consumos_materiais

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `unidade` | `nvarchar(20)` | não | `'manutencao'` |  |
| `maquina_id` | `bigint` | não |  | FK → `maquinas.id` |
| `ordem_producao_id` | `bigint` | não |  | FK → `ordens_producao.id` |
| `turno` | `tinyint` | sim |  |  |
| `apontado_em` | `datetime` | não |  |  |
| `dia` | `date` | não |  |  |
| `origem` | `nvarchar(12)` | não | `'aplicativo'` |  |
| `observacao` | `nvarchar(500)` | sim |  |  |
| `excluido_em` | `datetime` | sim |  |  |
| `excluido_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `status_protheus` | `nvarchar(12)` | não | `'pendente'` |  |
| `aprovado_em` | `datetime` | sim |  |  |
| `aprovado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `enviado_protheus_em` | `datetime` | sim |  |  |

**Índices:** `consumos_materiais_maquina_op` (maquina_id, ordem_producao_id, excluido_em) · `consumos_materiais_ordem_producao_id_excluido_em_index` (ordem_producao_id, excluido_em)

### consumos_materiais_itens

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `consumo_material_id` | `bigint` | não |  | FK → `consumos_materiais.id` |
| `produto` | `nvarchar(30)` | não |  |  |
| `descricao` | `nvarchar(120)` | sim |  |  |
| `um` | `nvarchar(2)` | sim |  |  |
| `consumo_material` | `decimal(18,` | sim | `'0'` |  |
| `consumo_master` | `decimal(18,` | sim | `'0'` |  |
| `consumo_aditivo` | `decimal(18,` | sim | `'0'` |  |
| `consumo_moido` | `decimal(18,` | sim | `'0'` |  |
| `descarte` | `decimal(18,` | sim | `'0'` |  |
| `moido_gerado` | `decimal(18,` | sim | `'0'` |  |
| `sobra_final` | `decimal(18,` | sim | `'0'` |  |

**Índices:** `consumos_materiais_itens_consumo_material_id_produto_index` (consumo_material_id, produto)

### controle_apis

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `chave` | `nvarchar(150)` | não |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `motivo` | `nvarchar(300)` | sim |  |  |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `controle_apis_chave_unique` único (chave)

### controle_apis_historico

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `chave` | `nvarchar(150)` | não |  |  |
| `ativo` | `bit` | não |  |  |
| `motivo` | `nvarchar(300)` | sim |  |  |
| `data_hora` | `datetime` | não |  |  |
| `usuario_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `controle_apis_historico_chave_index` (chave) · `controle_apis_historico_data_hora_index` (data_hora)

### dispositivos_iot

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `codigo` | `nvarchar(40)` | não |  |  |
| `nome` | `nvarchar(120)` | não |  |  |
| `tipo` | `nvarchar(20)` | não |  |  |
| `protocolo` | `nvarchar(20)` | não |  |  |
| `endereco` | `nvarchar(200)` | sim |  |  |
| `porta` | `int` | sim |  |  |
| `topico` | `nvarchar(250)` | sim |  |  |
| `maquina_id` | `bigint` | sim |  | FK → `maquinas.id` |
| `ultimo_sinal_em` | `datetime` | sim |  |  |
| `observacao` | `nvarchar(500)` | sim |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `unidade` | `nvarchar(20)` | não | `'manutencao'` |  |

**Índices:** `dispositivos_iot_codigo_unique` único (codigo) · `dispositivos_iot_maquina_id_index` (maquina_id) · `dispositivos_iot_unidade_index` (unidade)

**Regras (CHECK, só no SQL Server):** `ck_dispositivos_iot_unidade`: `unidade IN ('manutencao', 'tecnologia', 'ferramentaria', 'ambos')`

### edificacoes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `unidade` | `nvarchar(20)` | não | `'manutencao'` |  |
| `planta_id` | `bigint` | não |  | FK → `plantas.id` |
| `codigo` | `nvarchar(20)` | não |  |  |
| `nome` | `nvarchar(120)` | não |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `edificacoes_planta_id_codigo_unique` único (planta_id, codigo) · `edificacoes_unidade_index` (unidade)

**Regras (CHECK, só no SQL Server):** `ck_edificacoes_unidade`: `unidade IN ('manutencao', 'tecnologia', 'ferramentaria', 'ambos')`

### empenhos_op

**Origem:** Protheus — sincronizada de `[ALUMBRAPRD].[CMT8F4_145045_PR_PD].[dbo].[SD4010]` (procedure `dbo.sp_sincronizar_empenhos_op`) · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `d4_filial` | `nvarchar(8)` | não | `''` |  |
| `d4_cod` | `nvarchar(30)` | não | `''` |  |
| `d4_op` | `nvarchar(20)` | não | `''` |  |
| `op_numero` | `nvarchar(20)` | não | `''` |  |
| `d4_local` | `nvarchar(4)` | não | `''` |  |
| `d4_data` | `nchar(8)` | não | `''` |  |
| `d4_qtdeori` | `float(53)` | não | `'0'` |  |
| `d4_quant` | `float(53)` | não | `'0'` |  |
| `d4_trt` | `nvarchar(3)` | não | `''` |  |
| `d4_lotectl` | `nvarchar(20)` | não | `''` |  |
| `d4_oporig` | `nvarchar(20)` | não | `''` |  |
| `d_e_l_e_t_` | `nchar(1)` | não | `' '` |  |
| `r_e_c_n_o_` | `int` | não |  |  |
| `sincronizado_em` | `datetime` | sim |  |  |

**Índices:** `empenhos_op_r_e_c_n_o__unique` único (r_e_c_n_o_) · `empenhos_op_op_numero_d4_filial_index` (op_numero, d4_filial) · `empenhos_op_d4_cod_index` (d4_cod)

### entra_sincronizacao_agenda

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `ativo` | `bit` | não | `'1'` |  |
| `dias_semana` | `nvarchar(20)` | não | `'1,2,3,4,5,6,7'` |  |
| `horarios` | `nvarchar(100)` | não | `'04:47'` |  |
| `usuarios` | `bit` | não | `'1'` |  |
| `grupos` | `bit` | não | `'1'` |  |
| `espelhar_situacao` | `bit` | não | `'0'` |  |
| `refletir_no_entra` | `bit` | não | `'0'` |  |
| `executar_agora_em` | `datetime` | sim |  |  |
| `executar_agora_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

### entra_sincronizacao_historico

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `alterado_em` | `datetime` | não |  |  |
| `alterado_por_id` | `bigint` | não |  | FK → `usuarios.id` |
| `resumo` | `nvarchar(1000)` | não |  |  |
| `antes` | `nvarchar(max)` | sim |  |  |
| `depois` | `nvarchar(max)` | sim |  |  |

**Índices:** `entra_sincronizacao_historico_alterado_em_index` (alterado_em)

### entra_sincronizacao_mudancas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `sincronizacao_id` | `bigint` | sim |  | FK → `entra_sincronizacoes.id` |
| `data_hora` | `datetime` | não |  |  |
| `tipo` | `nvarchar(10)` | não |  |  |
| `usuario_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `grupo_id` | `bigint` | sim |  | FK → `grupos.id` |
| `acao` | `nvarchar(30)` | não |  |  |
| `sentido` | `nvarchar(20)` | não |  |  |
| `feito_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `detalhe` | `nvarchar(500)` | sim |  |  |

**Índices:** `entra_sincronizacao_mudancas_data_hora_index` (data_hora)

### entra_sincronizacoes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `origem` | `nvarchar(20)` | não |  |  |
| `solicitado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `iniciado_em` | `datetime` | não |  |  |
| `terminado_em` | `datetime` | sim |  |  |
| `situacao` | `nvarchar(20)` | não |  |  |
| `resumo` | `nvarchar(max)` | sim |  |  |
| `mensagem` | `nvarchar(1000)` | sim |  |  |

**Índices:** `entra_sincronizacoes_origem_iniciado_em_index` (origem, iniciado_em)

### erros_apis

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `data_hora` | `datetime` | não |  |  |
| `api` | `nvarchar(20)` | não |  |  |
| `rota` | `nvarchar(150)` | não |  |  |
| `metodo` | `nvarchar(7)` | não |  |  |
| `caminho` | `nvarchar(300)` | não |  |  |
| `status` | `smallint` | não |  |  |
| `duracao_ms` | `int` | não | `'0'` |  |
| `usuario_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `ip` | `nvarchar(45)` | sim |  |  |
| `mensagem` | `nvarchar(300)` | sim |  |  |

**Índices:** `erros_apis_api_data_hora_index` (api, data_hora) · `erros_apis_data_hora_index` (data_hora)

### estoque_movimentacoes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `produto_id` | `bigint` | não |  | FK → `estoque_produtos.id` |
| `tipo` | `nvarchar(20)` | não |  |  |
| `quantidade` | `int` | não |  |  |
| `saldo` | `int` | não |  |  |
| `valor_unitario` | `decimal(14,` | sim |  |  |
| `ordem_servico_id` | `bigint` | sim |  | FK → `ordens_servico.id` |
| `observacao` | `nvarchar(500)` | sim |  |  |
| `usuario_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `criado_em` | `datetime` | não |  |  |

**Índices:** `estoque_movimentacoes_produto_id_id_index` (produto_id, id) · `estoque_movimentacoes_ordem_servico_id_index` (ordem_servico_id)

**Regras (CHECK, só no SQL Server):** `ck_estoque_movimentacoes_tipo`: `tipo IN ('entrada', 'ajuste', 'saida_os', 'devolucao')`

### estoque_produtos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `unidade` | `nvarchar(20)` | não | `'tecnologia'` |  |
| `descricao` | `nvarchar(200)` | não |  |  |
| `marca` | `nvarchar(100)` | sim |  |  |
| `quantidade` | `int` | não | `'0'` |  |
| `valor_unitario` | `decimal(14,` | sim |  |  |
| `centro_custo` | `nvarchar(20)` | sim |  |  |
| `observacao` | `nvarchar(500)` | sim |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `estoque_produtos_ativo_descricao_index` (ativo, descricao) · `estoque_produtos_unidade_index` (unidade)

**Regras (CHECK, só no SQL Server):** `ck_estoque_produtos_unidade`: `unidade IN ('manutencao', 'tecnologia', 'ferramentaria', 'ambos')` · `ck_estoque_produtos_quantidade`: `quantidade >= 0`

### estruturas_produto

**Origem:** Protheus — sincronizada de `Compras.SG1` · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `g1_filial` | `nvarchar(8)` | não | `''` |  |
| `g1_cod` | `nvarchar(30)` | não |  | código → `produtos_protheus.b1_cod` (sem FK) |
| `g1_comp` | `nvarchar(30)` | não | `''` | código → `produtos_protheus.b1_cod` (sem FK) |
| `g1_trt` | `nvarchar(3)` | não | `''` |  |
| `g1_quant` | `float(53)` | não | `'0'` |  |
| `g1_perda` | `float(53)` | não | `'0'` |  |
| `g1_ini` | `nchar(8)` | não | `''` |  |
| `g1_fim` | `nchar(8)` | não | `''` |  |
| `g1_fixvar` | `nchar(1)` | não | `''` |  |
| `g1_revini` | `nvarchar(3)` | não | `''` |  |
| `g1_revfim` | `nvarchar(3)` | não | `''` |  |
| `d_e_l_e_t_` | `nchar(1)` | não | `' '` |  |
| `r_e_c_n_o_` | `int` | sim |  |  |
| `sincronizado_em` | `datetime` | sim |  |  |

**Índices:** `estruturas_produto_g1_filial_g1_cod_g1_comp_g1_trt_unique` único (g1_filial, g1_cod, g1_comp, g1_trt) · `estruturas_produto_g1_cod_index` (g1_cod) · `estruturas_produto_g1_comp_index` (g1_comp)

### failed_jobs

**Origem:** Infraestrutura do Laravel · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `uuid` | `nvarchar(255)` | não |  |  |
| `connection` | `nvarchar(255)` | não |  |  |
| `queue` | `nvarchar(255)` | não |  |  |
| `payload` | `nvarchar(max)` | não |  |  |
| `exception` | `nvarchar(max)` | não |  |  |
| `failed_at` | `datetime` | não | `CURRENT_TIMESTAMP` |  |

**Índices:** `failed_jobs_uuid_unique` único (uuid) · `failed_jobs_connection_queue_failed_at_index` (connection, queue, failed_at)

### faltas_produto

**Origem:** Protheus — sincronizada de `[ALUMBRAPRD].[CMT8F4_145045_PR_PD].[dbo].[ZB5010]` (procedure `dbo.sp_sincronizar_faltas_produto`) · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `zb5_filial` | `nvarchar(6)` | não | `''` |  |
| `zb5_doc` | `nvarchar(10)` | não | `''` |  |
| `zb5_produt` | `nvarchar(16)` | não | `''` |  |
| `zb5_qtdsol` | `float(53)` | não | `'0'` |  |
| `zb5_qtdate` | `float(53)` | não | `'0'` |  |
| `zb5_pedido` | `nvarchar(6)` | não | `''` |  |
| `zb5_vlped` | `float(53)` | não | `'0'` |  |
| `zb5_solici` | `nvarchar(19)` | não | `''` |  |
| `zb5_dtsoli` | `nchar(8)` | não | `''` |  |
| `zb5_horini` | `nvarchar(8)` | não | `''` |  |
| `zb5_dtaten` | `nchar(8)` | não | `''` |  |
| `zb5_horfim` | `nvarchar(8)` | não | `''` |  |
| `zb5_atendi` | `nvarchar(19)` | não | `''` |  |
| `zb5_status` | `nchar(1)` | não | `'P'` |  |
| `solicitado_em` | `datetime` | sim |  |  |
| `atendido_em` | `datetime` | sim |  |  |
| `d_e_l_e_t_` | `nchar(1)` | não | `' '` |  |
| `r_e_c_n_o_` | `int` | não |  |  |
| `sincronizado_em` | `datetime` | sim |  |  |
| `c5_cliente` | `nvarchar(10)` | sim |  |  |
| `c5_lojacli` | `nvarchar(4)` | sim |  |  |

**Índices:** `faltas_produto_r_e_c_n_o__unique` único (r_e_c_n_o_) · `faltas_produto_zb5_produt_index` (zb5_produt) · `faltas_produto_zb5_status_solicitado_em_index` (zb5_status, solicitado_em) · `faltas_produto_atendido_em_index` (atendido_em)

### ferr_componente_etapas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `ferr_componente_id` | `bigint` | não |  | FK → `ferr_componentes.id` |
| `etapa_id` | `bigint` | não |  | FK → `ferr_etapas.id` |
| `ordem` | `smallint` | não |  |  |
| `concluida_em` | `datetime` | sim |  |  |
| `concluida_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `ferr_componente_etapas_ferr_componente_id_etapa_id_unique` único (ferr_componente_id, etapa_id)

### ferr_componentes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `solicitacao_id` | `bigint` | não |  | FK → `solicitacoes_servico.id` |
| `ordem_servico_id` | `bigint` | sim |  | FK → `ordens_servico.id` |
| `ordem_componente_id` | `bigint` | sim |  | FK → `os_ordem_componentes.id` |
| `componente_id` | `bigint` | não |  | FK → `os_componentes.id` |
| `quantidade` | `int` | não |  |  |
| `prioridade` | `smallint` | não |  |  |
| `imagem_caminho` | `nvarchar(255)` | sim |  |  |
| `imagem_nome` | `nvarchar(150)` | sim |  |  |
| `imagem_mime` | `nvarchar(80)` | sim |  |  |
| `estado` | `nvarchar(12)` | não | `'andamento'` |  |
| `etapa_atual_id` | `bigint` | sim |  | FK → `ferr_etapas.id` |
| `concluido_em` | `datetime` | sim |  |  |
| `excluido_em` | `datetime` | sim |  |  |
| `excluido_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `ferr_componentes_solicitacao_id_index` (solicitacao_id) · `ferr_componentes_ordem_servico_id_index` (ordem_servico_id) · `ferr_componentes_prioridade_index` (prioridade)

### ferr_etapas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `unidade` | `nvarchar(20)` | não | `'ferramentaria'` |  |
| `ordem` | `smallint` | não |  |  |
| `nome` | `nvarchar(60)` | não |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `ferr_etapas_ativo_ordem_index` (ativo, ordem) · `ferr_etapas_unidade_index` (unidade)

### ferr_ferramentas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `unidade` | `nvarchar(20)` | não | `'ferramentaria'` |  |
| `codigo` | `nvarchar(30)` | não |  |  |
| `descricao` | `nvarchar(150)` | não |  |  |
| `observacao` | `nvarchar(500)` | sim |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `ferr_ferramentas_codigo_unique` único (codigo) · `ferr_ferramentas_unidade_index` (unidade)

### ferr_lotes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `ferr_componente_id` | `bigint` | não |  | FK → `ferr_componentes.id` |
| `quantidade` | `int` | não |  |  |
| `etapa_atual_id` | `bigint` | sim |  | FK → `ferr_etapas.id` |
| `estado` | `nvarchar(12)` | não | `'andamento'` |  |
| `concluidas` | `nvarchar(400)` | não | `''` |  |
| `concluido_em` | `datetime` | sim |  |  |
| `encerrado_em` | `datetime` | sim |  |  |
| `juntado_no_id` | `bigint` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `ferr_lotes_ferr_componente_id_encerrado_em_index` (ferr_componente_id, encerrado_em)

### ferramentas

**Origem:** Mista — parte dos campos vem de `Compras.SH4` (Protheus), o resto é do Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `h4_filial` | `nvarchar(8)` | não | `''` |  |
| `h4_codigo` | `nvarchar(10)` | não |  |  |
| `h4_descri` | `nvarchar(120)` | não | `''` |  |
| `h4_quant` | `float(53)` | não | `'0'` |  |
| `h4_vidauti` | `float(53)` | não | `'0'` |  |
| `h4_tipovid` | `nchar(1)` | não | `''` |  |
| `h4_qtdcav` | `int` | não | `'0'` |  |
| `h4_qtdcavativas` | `int` | não | `'0'` |  |
| `unidade` | `nvarchar(20)` | não | `'manutencao'` |  |
| `d_e_l_e_t_` | `nchar(1)` | não | `' '` |  |
| `r_e_c_n_o_` | `int` | sim |  |  |
| `sincronizado_em` | `datetime` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `disponivel` | `bit` | não | `'1'` |  |

**Índices:** `ferramentas_h4_filial_h4_codigo_unique` único (h4_filial, h4_codigo) · `ferramentas_h4_codigo_index` (h4_codigo) · `ferramentas_unidade_index` (unidade)

**Regras (CHECK, só no SQL Server):** `ck_ferramentas_unidade`: `unidade IN ('manutencao', 'tecnologia', 'ferramentaria', 'ambos')` · `ck_ferramentas_cavidades`: `h4_qtdcavativas >= 0`

### filtros_usuarios

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `usuario_id` | `bigint` | não |  | FK → `usuarios.id` |
| `tela` | `nvarchar(40)` | não |  |  |
| `nome` | `nvarchar(80)` | não |  |  |
| `filtros` | `nvarchar(max)` | não |  |  |
| `padrao` | `bit` | não | `'0'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `atualizado_em` | `datetime` | sim |  |  |

**Índices:** `filtros_usuarios_usuario_id_tela_nome_unique` único (usuario_id, tela, nome)

### fornecedores

**Origem:** Protheus — sincronizada de `[ALUMBRAPRD].[CMT8F4_145045_PR_PD].[dbo].[SA2010]` (procedure `dbo.sp_sincronizar_fornecedores`) · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `a2_filial` | `nvarchar(8)` | não | `''` |  |
| `a2_cod` | `nvarchar(10)` | não | `''` |  |
| `a2_loja` | `nvarchar(4)` | não | `''` |  |
| `a2_nome` | `nvarchar(60)` | não | `''` |  |
| `a2_nreduz` | `nvarchar(40)` | não | `''` |  |
| `a2_tipo` | `nchar(1)` | não | `''` |  |
| `a2_cgc` | `nvarchar(20)` | não | `''` |  |
| `a2_inscr` | `nvarchar(20)` | não | `''` |  |
| `a2_end` | `nvarchar(80)` | não | `''` |  |
| `a2_bairro` | `nvarchar(40)` | não | `''` |  |
| `a2_mun` | `nvarchar(60)` | não | `''` |  |
| `a2_est` | `nchar(2)` | não | `''` |  |
| `a2_cep` | `nvarchar(10)` | não | `''` |  |
| `a2_ddd` | `nvarchar(5)` | não | `''` |  |
| `a2_tel` | `nvarchar(30)` | não | `''` |  |
| `a2_email` | `nvarchar(255)` | não | `''` |  |
| `a2_contato` | `nvarchar(40)` | não | `''` |  |
| `a2_msblql` | `nchar(1)` | não | `''` |  |
| `s_t_a_m_p_` | `datetime` | sim |  |  |
| `i_n_s_d_t_` | `datetime` | sim |  |  |
| `r_e_c_n_o_` | `int` | não |  |  |
| `sincronizado_em` | `datetime` | sim |  |  |

**Índices:** `fornecedores_r_e_c_n_o__unique` único (r_e_c_n_o_) · `fornecedores_a2_cod_a2_loja_index` (a2_cod, a2_loja) · `fornecedores_a2_nome_index` (a2_nome)

### grupo_permissoes

**Origem:** Sistema OEE · **Chave primária:** `grupo_id, permissao`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `grupo_id` | `bigint` | não |  | PK; FK → `grupos.id` |
| `permissao` | `nvarchar(60)` | não |  | PK |

### grupo_usuario

**Origem:** Sistema OEE · **Chave primária:** `grupo_id, usuario_id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `grupo_id` | `bigint` | não |  | PK; FK → `grupos.id` |
| `usuario_id` | `bigint` | não |  | PK; FK → `usuarios.id` |

**Índices:** `ix_grupo_usuario_usuario` (usuario_id, grupo_id)

### grupos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `nome` | `nvarchar(80)` | não |  |  |
| `descricao` | `nvarchar(300)` | sim |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `entra_id` | `nvarchar(36)` | sim |  |  |
| `entra_sincronizado_em` | `datetime` | sim |  |  |
| `perfis` | `nvarchar(max)` | sim |  |  |
| `desativado_pelo_entra_em` | `datetime` | sim |  |  |

**Índices:** `grupos_nome_unique` único (nome) · `grupos_entra_id_index` (entra_id)

### grupos_produto

**Origem:** Protheus — sincronizada de `[ALUMBRAPRD].[CMT8F4_145045_PR_PD].[dbo].[SBM010]` (procedure `dbo.sp_sincronizar_grupos_produto`) · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `bm_filial` | `nvarchar(8)` | não | `''` |  |
| `bm_grupo` | `nvarchar(10)` | não | `''` |  |
| `bm_desc` | `nvarchar(60)` | não | `''` |  |
| `r_e_c_n_o_` | `int` | não |  |  |
| `sincronizado_em` | `datetime` | sim |  |  |

**Índices:** `grupos_produto_r_e_c_n_o__unique` único (r_e_c_n_o_) · `grupos_produto_bm_grupo_index` (bm_grupo)

### integra_cegonhas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `id_post` | `bigint` | não |  |  |
| `nome_bebe` | `nvarchar(80)` | sim |  |  |
| `nascimento` | `date` | sim |  |  |
| `sexo` | `nvarchar(10)` | não | `'menino'` |  |
| `usuario_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `parentesco` | `nvarchar(20)` | não | `'pai'` |  |
| `setor` | `nvarchar(100)` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `integra_cegonhas_id_post_unique` único (id_post) · `integra_cegonhas_usuario_id_index` (usuario_id)

### integra_comentarios

**Origem:** Sistema OEE · **Chave primária:** `id_comentario`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id_comentario` | `int` | não |  | PK |
| `editado_em` | `datetime` | sim |  |  |
| `excluido_em` | `datetime` | sim |  |  |
| `excluido_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

### integra_de_para_grupos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `id_grupo_intranet` | `int` | não |  |  |
| `nome_intranet` | `nvarchar(150)` | sim |  |  |
| `grupo_id` | `bigint` | sim |  | FK → `grupos.id` |
| `todos` | `bit` | não | `'0'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `integra_de_para_grupos_id_grupo_intranet_unique` único (id_grupo_intranet)

### integra_eventos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `id_post` | `int` | sim |  |  |
| `id_comentario` | `int` | sim |  |  |
| `id_tag` | `int` | sim |  |  |
| `acao` | `nvarchar(30)` | não |  |  |
| `detalhes` | `nvarchar(max)` | sim |  |  |
| `usuario_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `ip` | `nvarchar(45)` | sim |  |  |
| `em` | `datetime` | não |  |  |

**Índices:** `integra_eventos_id_post_em_index` (id_post, em) · `integra_eventos_em_index` (em)

### integra_imagens

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `id_post` | `int` | sim |  |  |
| `arquivo` | `nvarchar(255)` | não |  |  |
| `nome_original` | `nvarchar(255)` | sim |  |  |
| `tipo` | `nvarchar(100)` | sim |  |  |
| `tamanho` | `bigint` | sim |  |  |
| `origem` | `nvarchar(20)` | não | `'portal'` |  |
| `enviado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `enviado_em` | `datetime` | não |  |  |

**Índices:** `integra_imagens_arquivo_unique` único (arquivo) · `integra_imagens_id_post_index` (id_post) · `integra_imagens_nome_original_index` (nome_original)

### integra_importacoes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `situacao` | `nvarchar(20)` | não | `'executando'` |  |
| `tabela_atual` | `nvarchar(20)` | sim |  |  |
| `progresso` | `nvarchar(max)` | sim |  |  |
| `mensagem` | `nvarchar(max)` | sim |  |  |
| `usuario_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `iniciado_em` | `datetime` | não |  |  |
| `sinal_em` | `datetime` | sim |  |  |
| `concluido_em` | `datetime` | sim |  |  |

**Índices:** `integra_importacoes_situacao_iniciado_em_index` (situacao, iniciado_em)

### integra_leituras

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `usuario_id` | `bigint` | não |  | FK → `usuarios.id` |
| `id_post` | `int` | não |  |  |
| `comentarios_lidos_em` | `datetime` | não |  |  |

**Índices:** `integra_leituras_usuario_id_id_post_unique` único (usuario_id, id_post)

### integra_postagens

**Origem:** Sistema OEE · **Chave primária:** `id_post`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id_post` | `int` | não |  | PK |
| `titulo` | `nvarchar(150)` | sim |  |  |
| `publicar_em` | `datetime` | sim |  |  |
| `publicado_em` | `datetime` | sim |  |  |
| `publicado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `fixado_ate` | `datetime` | sim |  |  |
| `avisar_email` | `bit` | não | `'0'` |  |
| `editado_em` | `datetime` | sim |  |  |
| `editado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `excluido_em` | `datetime` | sim |  |  |
| `excluido_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `origem` | `nvarchar(20)` | não | `'portal'` |  |

**Índices:** `integra_postagens_publicar_em_index` (publicar_em) · `integra_postagens_fixado_ate_index` (fixado_ate)

### integra_publicos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `id_post` | `int` | não |  |  |
| `grupo_id` | `bigint` | sim |  | FK → `grupos.id` |

**Índices:** `integra_publicos_id_post_grupo_id_unique` único (id_post, grupo_id) · `integra_publicos_grupo_id_index` (grupo_id)

### integra_tags_desativadas

**Origem:** Sistema OEE · **Chave primária:** `id_tag`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id_tag` | `int` | não |  | PK |
| `desativada_em` | `datetime` | não |  |  |
| `desativada_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

### job_batches

**Origem:** Infraestrutura do Laravel · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `nvarchar(255)` | não |  | PK |
| `name` | `nvarchar(255)` | não |  |  |
| `total_jobs` | `int` | não |  |  |
| `pending_jobs` | `int` | não |  |  |
| `failed_jobs` | `int` | não |  |  |
| `failed_job_ids` | `nvarchar(max)` | não |  |  |
| `options` | `nvarchar(max)` | sim |  |  |
| `cancelled_at` | `int` | sim |  |  |
| `created_at` | `int` | não |  |  |
| `finished_at` | `int` | sim |  |  |

### jobs

**Origem:** Infraestrutura do Laravel · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `queue` | `nvarchar(255)` | não |  |  |
| `payload` | `nvarchar(max)` | não |  |  |
| `attempts` | `smallint` | não |  |  |
| `reserved_at` | `int` | sim |  |  |
| `available_at` | `int` | não |  |  |
| `created_at` | `int` | não |  |  |

**Índices:** `jobs_queue_index` (queue)

### legendas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `codigo` | `nvarchar(12)` | não |  |  |
| `descricao` | `nvarchar(120)` | não |  |  |
| `tipo` | `nvarchar(20)` | não |  |  |
| `cor` | `nvarchar(7)` | não |  |  |
| `ordem` | `int` | não | `'0'` |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `unidade` | `nvarchar(20)` | não | `'manutencao'` |  |
| `exige_op` | `bit` | não | `'0'` |  |
| `abre_ss_unidade` | `nvarchar(20)` | sim |  |  |
| `abre_ss_area_executante_id` | `bigint` | sim |  | FK → `os_areas_executantes.id` |
| `exibir_dashboards` | `bit` | não | `'1'` |  |

**Índices:** `legendas_codigo_unique` único (codigo) · `legendas_unidade_index` (unidade)

**Regras (CHECK, só no SQL Server):** `ck_legendas_tipo`: `tipo IN ('produzindo', 'parada', 'planejada', 'desligada')` · `ck_legendas_unidade`: `unidade IN ('manutencao', 'tecnologia', 'ferramentaria', 'ambos')`

### linhas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `planta_id` | `bigint` | não |  | FK → `plantas.id` |
| `codigo` | `nvarchar(20)` | não |  |  |
| `nome` | `nvarchar(120)` | não |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `unidade` | `nvarchar(20)` | não | `'manutencao'` |  |
| `edificacao_id` | `bigint` | sim |  | FK → `edificacoes.id` |

**Índices:** `linhas_planta_id_codigo_unique` único (planta_id, codigo) · `linhas_unidade_index` (unidade) · `linhas_edificacao_id_index` (edificacao_id)

**Regras (CHECK, só no SQL Server):** `ck_linhas_unidade`: `unidade IN ('manutencao', 'tecnologia', 'ferramentaria', 'ambos')`

### maos_de_obra

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `b1_cod` | `nvarchar(30)` | não |  |  |
| `fator_servico` | `decimal(6,` | sim | `'0'` |  |
| `unidade` | `nvarchar(20)` | não | `'manutencao'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `maos_de_obra_b1_cod_unique` único (b1_cod)

### maquinas

**Origem:** Mista — parte dos campos vem de `Compras.SHB` (Protheus), o resto é do Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `linha_id` | `bigint` | sim |  | FK → `linhas.id` |
| `codigo` | `nvarchar(30)` | não |  |  |
| `nome` | `nvarchar(120)` | não |  |  |
| `fabricante` | `nvarchar(120)` | sim |  |  |
| `modelo` | `nvarchar(120)` | sim |  |  |
| `ciclo_ideal_s` | `float(53)` | sim |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `centro_custo` | `nvarchar(20)` | sim |  | código → `centros_custo.ctt_custo` (sem FK) |
| `micro_parada_s` | `int` | sim |  |  |
| `macro_parada_s` | `int` | sim |  |  |
| `iot1_id` | `nvarchar(100)` | sim |  |  |
| `iot1_canal` | `nvarchar(100)` | sim |  |  |
| `iot1_tipo` | `nvarchar(20)` | sim |  |  |
| `iot2_id` | `nvarchar(100)` | sim |  |  |
| `iot2_canal` | `nvarchar(100)` | sim |  |  |
| `iot2_tipo` | `nvarchar(20)` | sim |  |  |
| `iot3_id` | `nvarchar(100)` | sim |  |  |
| `iot3_canal` | `nvarchar(100)` | sim |  |  |
| `iot3_tipo` | `nvarchar(20)` | sim |  |  |
| `hb_filial` | `nvarchar(8)` | sim |  |  |
| `r_e_c_n_o_` | `int` | sim |  |  |
| `d_e_l_e_t_` | `nchar(1)` | não | `' '` |  |
| `sincronizado_em` | `datetime` | sim |  |  |
| `excluida_protheus_em` | `datetime` | sim |  |  |
| `iot1_dispositivo_id` | `bigint` | sim |  | FK → `dispositivos_iot.id` |
| `iot2_dispositivo_id` | `bigint` | sim |  | FK → `dispositivos_iot.id` |
| `iot3_dispositivo_id` | `bigint` | sim |  | FK → `dispositivos_iot.id` |
| `unidade` | `nvarchar(20)` | não | `'manutencao'` |  |
| `situacao` | `nvarchar(12)` | sim |  |  |
| `situacao_desde` | `datetime` | sim |  |  |
| `situacao_legenda_id` | `bigint` | sim |  | FK → `legendas.id` |
| `ordem_producao_id` | `bigint` | sim |  | FK → `ordens_producao.id` |
| `calendario_id` | `bigint` | sim |  | FK → `calendarios.id` |
| `dias_semana` | `nvarchar(7)` | sim |  |  |
| `jornada_inicio` | `nvarchar(5)` | sim |  |  |
| `jornada_fim` | `nvarchar(5)` | sim |  |  |
| `horarios_semana` | `nvarchar(200)` | sim |  |  |
| `micro_parada_ms` | `int` | sim |  |  |
| `macro_parada_ms` | `int` | sim |  |  |
| `turnos_semana` | `nvarchar(1000)` | sim |  |  |
| `liberado_ss` | `bit` | não | `'1'` |  |

**Índices:** `maquinas_codigo_unique` único (codigo) · `maquinas_centro_custo_index` (centro_custo) · `maquinas_hb_filial_r_e_c_n_o__index` (hb_filial, r_e_c_n_o_) · `maquinas_unidade_index` (unidade)

**Regras (CHECK, só no SQL Server):** `ck_maquinas_paradas`: `micro_parada_s IS NULL OR macro_parada_s IS NULL OR macro_parada_s > micro_parada_s` · `ck_maquinas_iot1_tipo`: `iot1_tipo IS NULL OR iot1_tipo IN ('producao', 'refugo')` · `ck_maquinas_iot2_tipo`: `iot2_tipo IS NULL OR iot2_tipo IN ('producao', 'refugo')` · `ck_maquinas_iot3_tipo`: `iot3_tipo IS NULL OR iot3_tipo IN ('producao', 'refugo')` · `ck_maquinas_d_e_l_e_t_`: `d_e_l_e_t_ IN (' ', '*')` · `ck_maquinas_ativa_com_linha`: `ativo = 0 OR linha_id IS NOT NULL` · `ck_maquinas_ativa_nao_excluida`: `ativo = 0 OR d_e_l_e_t_ <> '*'` · `ck_maquinas_unidade`: `unidade IN ('manutencao', 'tecnologia', 'ferramentaria', 'ambos')` · `ck_maquinas_situacao`: `situacao IS NULL OR situacao IN ('produzindo', 'parada')`

### metas_producao

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `produto` | `nvarchar(30)` | não |  |  |
| `revisao` | `nvarchar(3)` | não | `''` |  |
| `item_mo` | `nvarchar(30)` | sim |  |  |
| `horas` | `float(53)` | sim |  |  |
| `base` | `float(53)` | sim |  |  |
| `por_minuto` | `float(53)` | sim |  |  |
| `vigente_desde` | `datetime` | não |  |  |
| `registrado_em` | `datetime` | não |  |  |
| `fator_servico` | `float(53)` | sim |  |  |

**Índices:** `metas_producao_produto_revisao_vigente_desde_index` (produto, revisao, vigente_desde)

### metas_producao_horas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `maquina_id` | `bigint` | não |  | FK → `maquinas.id` |
| `ordem_producao_id` | `bigint` | não |  | FK → `ordens_producao.id` |
| `dia` | `date` | não |  |  |
| `hora_inicio` | `datetime` | não |  |  |
| `meta_por_minuto` | `float(53)` | sim |  |  |
| `segundos` | `int` | não | `'0'` |  |
| `meta` | `float(53)` | sim |  |  |
| `pecas` | `int` | não | `'0'` |  |
| `atualizado_em` | `datetime` | sim |  |  |

**Índices:** `metas_producao_horas_maquina_id_hora_inicio_ordem_producao_id_unique` único (maquina_id, hora_inicio, ordem_producao_id) · `metas_producao_horas_dia_maquina_id_index` (dia, maquina_id)

### monitor_apis

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `codigo` | `nvarchar(60)` | não |  |  |
| `nome` | `nvarchar(150)` | não |  |  |
| `descricao` | `nvarchar(max)` | sim |  |  |
| `sistema_origem` | `nvarchar(40)` | não |  |  |
| `ambiente` | `nvarchar(20)` | não | `'producao'` |  |
| `base_url` | `nvarchar(500)` | não |  |  |
| `versao` | `nvarchar(20)` | sim |  |  |
| `situacao` | `nvarchar(20)` | não | `'rascunho'` |  |
| `criticidade` | `nvarchar(10)` | não | `'media'` |  |
| `responsavel_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `responsavel_email` | `nvarchar(160)` | sim |  |  |
| `auth_tipo` | `nvarchar(20)` | não | `'nenhuma'` |  |
| `auth_cabecalho` | `nvarchar(60)` | sim |  |  |
| `auth_valor_cifrado` | `nvarchar(max)` | sim |  |  |
| `documentacao_url` | `nvarchar(500)` | sim |  |  |
| `openapi_url` | `nvarchar(500)` | sim |  |  |
| `dados_pessoais` | `bit` | não | `'0'` |  |
| `validar_tls` | `bit` | não | `'1'` |  |
| `falhas_para_incidente` | `smallint` | não | `'3'` |  |
| `limite_req_min` | `int` | sim |  |  |
| `descontinuacao_em` | `date` | sim |  |  |
| `cert_expira_em` | `datetime` | sim |  |  |
| `cert_verificado_em` | `datetime` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `monitor_apis_codigo_unique` único (codigo) · `monitor_apis_situacao_criticidade_index` (situacao, criticidade)

### monitor_apis_alertas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `incidente_id` | `bigint` | não |  |  |
| `api_id` | `bigint` | não |  |  |
| `tipo` | `nvarchar(20)` | não |  |  |
| `titulo` | `nvarchar(200)` | não |  |  |
| `texto` | `nvarchar(max)` | não |  |  |
| `criado_em` | `datetime` | não |  |  |
| `email_enviado_em` | `datetime` | sim |  |  |
| `email_tentativas` | `smallint` | não | `'0'` |  |
| `email_erro` | `nvarchar(300)` | sim |  |  |

**Índices:** `monitor_apis_alertas_email_enviado_em_index` (email_enviado_em)

### monitor_apis_chaves

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `api_id` | `bigint` | não |  | FK → `monitor_apis.id` |
| `consumidor_id` | `bigint` | sim |  | FK → `monitor_apis_consumidores.id` |
| `tipo` | `nvarchar(12)` | não | `'consumo'` |  |
| `descricao` | `nvarchar(150)` | sim |  |  |
| `prefixo` | `nvarchar(16)` | não |  |  |
| `hash` | `nvarchar(64)` | não |  |  |
| `escopos` | `nvarchar(300)` | sim |  |  |
| `expira_em` | `datetime` | sim |  |  |
| `revogada_em` | `datetime` | sim |  |  |
| `revogada_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `ultimo_uso_em` | `datetime` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `monitor_apis_chaves_prefixo_unique` único (prefixo) · `monitor_apis_chaves_api_id_tipo_index` (api_id, tipo)

### monitor_apis_consumidores

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `nome` | `nvarchar(150)` | não |  |  |
| `tipo` | `nvarchar(20)` | não | `'sistema'` |  |
| `contato_nome` | `nvarchar(120)` | sim |  |  |
| `contato_email` | `nvarchar(160)` | sim |  |  |
| `observacao` | `nvarchar(max)` | sim |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

### monitor_apis_endpoints

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `api_id` | `bigint` | não |  | FK → `monitor_apis.id` |
| `metodo` | `nvarchar(7)` | não | `'GET'` |  |
| `caminho` | `nvarchar(300)` | não |  |  |
| `descricao` | `nvarchar(200)` | sim |  |  |
| `monitorar` | `bit` | não | `'1'` |  |
| `status_esperado` | `smallint` | não | `'200'` |  |
| `timeout_s` | `smallint` | não | `'10'` |  |
| `intervalo_min` | `smallint` | não | `'5'` |  |
| `latencia_alerta_ms` | `int` | sim |  |  |
| `ultima_verificacao_em` | `datetime` | sim |  |  |
| `ultimo_ok` | `bit` | sim |  |  |
| `falhas_seguidas` | `smallint` | não | `'0'` |  |
| `excluido_em` | `datetime` | sim |  |  |
| `excluido_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `monitor_apis_endpoints_monitorar_ultima_verificacao_em_index` (monitorar, ultima_verificacao_em)

### monitor_apis_eventos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `usuario_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `acao` | `nvarchar(30)` | não |  |  |
| `entidade` | `nvarchar(40)` | não |  |  |
| `entidade_id` | `bigint` | sim |  |  |
| `resumo` | `nvarchar(300)` | sim |  |  |
| `antes` | `nvarchar(max)` | sim |  |  |
| `depois` | `nvarchar(max)` | sim |  |  |
| `ip` | `nvarchar(45)` | sim |  |  |
| `data_hora` | `datetime` | não |  |  |

**Índices:** `monitor_apis_eventos_entidade_entidade_id_index` (entidade, entidade_id) · `monitor_apis_eventos_data_hora_index` (data_hora)

### monitor_apis_incidentes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `api_id` | `bigint` | não |  | FK → `monitor_apis.id` |
| `endpoint_id` | `bigint` | sim |  |  |
| `tipo` | `nvarchar(20)` | não | `'disponibilidade'` |  |
| `severidade` | `nvarchar(10)` | não | `'media'` |  |
| `resumo` | `nvarchar(300)` | não |  |  |
| `aberto_em` | `datetime` | não |  |  |
| `reconhecido_em` | `datetime` | sim |  |  |
| `reconhecido_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `fechado_em` | `datetime` | sim |  |  |
| `fechamento` | `nvarchar(20)` | sim |  |  |
| `fechado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `nota` | `nvarchar(max)` | sim |  |  |

**Índices:** `monitor_apis_incidentes_api_id_fechado_em_index` (api_id, fechado_em)

### monitor_apis_requisicoes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `api_id` | `bigint` | não |  |  |
| `chave_id` | `bigint` | sim |  |  |
| `ocorrido_em` | `datetime` | não |  |  |
| `metodo` | `nvarchar(7)` | não |  |  |
| `caminho` | `nvarchar(300)` | não |  |  |
| `status` | `smallint` | não |  |  |
| `latencia_ms` | `int` | sim |  |  |
| `ip` | `nvarchar(45)` | sim |  |  |
| `consumidor` | `nvarchar(100)` | sim |  |  |

**Índices:** `monitor_apis_requisicoes_api_id_ocorrido_em_index` (api_id, ocorrido_em) · `monitor_apis_requisicoes_ocorrido_em_index` (ocorrido_em)

### monitor_apis_verificacoes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `endpoint_id` | `bigint` | não |  |  |
| `api_id` | `bigint` | não |  |  |
| `executado_em` | `datetime` | não |  |  |
| `status_http` | `smallint` | sim |  |  |
| `latencia_ms` | `int` | sim |  |  |
| `ok` | `bit` | não |  |  |
| `erro` | `nvarchar(400)` | sim |  |  |

**Índices:** `monitor_apis_verificacoes_api_id_executado_em_index` (api_id, executado_em) · `monitor_apis_verificacoes_endpoint_id_executado_em_index` (endpoint_id, executado_em) · `monitor_apis_verificacoes_executado_em_index` (executado_em)

### motivos_parada

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `codigo` | `nvarchar(20)` | não |  |  |
| `descricao` | `nvarchar(200)` | não |  |  |
| `categoria` | `nvarchar(60)` | sim |  |  |
| `planejada` | `bit` | não | `'0'` |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `motivos_parada_codigo_unique` único (codigo)

### movimentos_producao

**Origem:** Protheus — sincronizada de `[ALUMBRAPRD].[CMT8F4_145045_PR_PD].[dbo].[SD3010]` (procedure `dbo.sp_sincronizar_movimentos_producao`) · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `d3_filial` | `nvarchar(8)` | não | `''` |  |
| `d3_tm` | `nvarchar(3)` | não | `''` |  |
| `d3_cf` | `nvarchar(3)` | não | `''` |  |
| `d3_cod` | `nvarchar(30)` | não | `''` | código → `produtos_protheus.b1_cod` (sem FK) |
| `d3_um` | `nvarchar(2)` | não | `''` |  |
| `d3_quant` | `float(53)` | não | `'0'` |  |
| `d3_local` | `nvarchar(4)` | não | `''` |  |
| `d3_doc` | `nvarchar(20)` | não | `''` |  |
| `d3_emissao` | `nchar(8)` | não | `''` |  |
| `d3_numseq` | `nvarchar(10)` | não | `''` |  |
| `d3_custo1` | `float(53)` | não | `'0'` |  |
| `d3_estorno` | `nchar(1)` | não | `''` |  |
| `op` | `nvarchar(20)` | não | `''` |  |
| `op_numero` | `nvarchar(20)` | não | `''` | código → `ordens_producao.numero` (sem FK) |
| `tipo` | `nvarchar(20)` | não | `'outro'` |  |
| `d_e_l_e_t_` | `nchar(1)` | não | `' '` |  |
| `r_e_c_n_o_` | `int` | não |  |  |
| `sincronizado_em` | `datetime` | sim |  |  |
| `custo_medio` | `float(53)` | sim |  |  |

**Índices:** `movimentos_producao_r_e_c_n_o__unique` único (r_e_c_n_o_) · `movimentos_producao_op_numero_d3_filial_index` (op_numero, d3_filial) · `movimentos_producao_d3_emissao_index` (d3_emissao)

### notas_entrada_compra

**Origem:** Protheus — sincronizada de `[ALUMBRAPRD].[CMT8F4_145045_PR_PD].[dbo].[SD1010] + [SF1010] + [SE2010]` (procedure `dbo.sp_sincronizar_notas_pedidos_compra`) · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `d1_filial` | `nvarchar(8)` | não | `''` |  |
| `d1_doc` | `nvarchar(12)` | não | `''` |  |
| `d1_serie` | `nvarchar(3)` | não | `''` |  |
| `d1_fornece` | `nvarchar(10)` | não | `''` |  |
| `d1_loja` | `nvarchar(4)` | não | `''` |  |
| `d1_item` | `nvarchar(4)` | não | `''` |  |
| `d1_cod` | `nvarchar(30)` | não | `''` |  |
| `d1_pedido` | `nvarchar(10)` | não | `''` |  |
| `d1_itempc` | `nvarchar(4)` | não | `''` |  |
| `d1_quant` | `float(53)` | não | `'0'` |  |
| `d1_vunit` | `float(53)` | não | `'0'` |  |
| `d1_total` | `float(53)` | não | `'0'` |  |
| `d1_valipi` | `float(53)` | não | `'0'` |  |
| `d1_emissao` | `nchar(8)` | não | `''` |  |
| `d1_dtdigit` | `nchar(8)` | não | `''` |  |
| `f1_prefixo` | `nvarchar(3)` | não | `''` |  |
| `f1_dupl` | `nvarchar(12)` | não | `''` |  |
| `s_t_a_m_p_` | `datetime` | sim |  |  |
| `i_n_s_d_t_` | `datetime` | sim |  |  |
| `r_e_c_n_o_` | `int` | não |  |  |
| `sincronizado_em` | `datetime` | sim |  |  |

**Índices:** `notas_entrada_compra_r_e_c_n_o__unique` único (r_e_c_n_o_) · `notas_entrada_compra_d1_pedido_d1_filial_index` (d1_pedido, d1_filial) · `notas_entrada_compra_f1_dupl_d1_fornece_d1_loja_index` (f1_dupl, d1_fornece, d1_loja)

### notas_fiscais_op

**Origem:** Protheus — sincronizada de `Compras.SD2` · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `d2_filial` | `nvarchar(8)` | não | `''` |  |
| `d2_doc` | `nvarchar(20)` | não | `''` |  |
| `d2_serie` | `nvarchar(3)` | não | `''` |  |
| `d2_item` | `nvarchar(4)` | não | `''` |  |
| `d2_cod` | `nvarchar(30)` | não | `''` | código → `produtos_protheus.b1_cod` (sem FK) |
| `d2_um` | `nvarchar(2)` | não | `''` |  |
| `d2_quant` | `float(53)` | não | `'0'` |  |
| `d2_local` | `nvarchar(4)` | não | `''` |  |
| `d2_emissao` | `nchar(8)` | não | `''` |  |
| `d2_custo1` | `float(53)` | não | `'0'` |  |
| `d2_cf` | `nvarchar(5)` | não | `''` |  |
| `d2_cliente` | `nvarchar(10)` | não | `''` |  |
| `d2_loja` | `nvarchar(4)` | não | `''` |  |
| `op` | `nvarchar(20)` | não | `''` |  |
| `op_numero` | `nvarchar(20)` | não | `''` | código → `ordens_producao.numero` (sem FK) |
| `d_e_l_e_t_` | `nchar(1)` | não | `' '` |  |
| `r_e_c_n_o_` | `int` | não |  |  |
| `sincronizado_em` | `datetime` | sim |  |  |
| `custo_medio` | `float(53)` | sim |  |  |

**Índices:** `notas_fiscais_op_r_e_c_n_o__unique` único (r_e_c_n_o_) · `notas_fiscais_op_op_numero_d2_filial_index` (op_numero, d2_filial) · `notas_fiscais_op_d2_emissao_index` (d2_emissao)

### notificacoes_dispensadas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `usuario_id` | `bigint` | não |  | FK → `usuarios.id` |
| `notificacao_id` | `nvarchar(190)` | não |  |  |
| `motivo` | `nvarchar(20)` | não |  |  |
| `dispensada_em` | `datetime` | não |  |  |

**Índices:** `uq_notificacoes_dispensadas` único (usuario_id, notificacao_id)

### operadores

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `unidade` | `nvarchar(20)` | não | `'manutencao'` |  |
| `usuario_id` | `bigint` | não |  | FK → `usuarios.id` |
| `nome` | `nvarchar(120)` | não |  |  |
| `matricula` | `nvarchar(20)` | sim |  |  |
| `centro_custo` | `nvarchar(20)` | sim |  |  |
| `calendario_id` | `bigint` | sim |  | FK → `calendarios.id` |
| `jornada_inicio` | `nvarchar(5)` | sim |  |  |
| `jornada_fim` | `nvarchar(5)` | sim |  |  |
| `intervalo_min` | `smallint` | não | `'60'` |  |
| `dias_semana` | `nvarchar(7)` | não | `'12345'` |  |
| `horarios_semana` | `nvarchar(200)` | sim |  |  |
| `turnos_semana` | `nvarchar(1000)` | sim |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `operadores_usuario_id_unique` único (usuario_id) · `operadores_unidade_ativo_index` (unidade, ativo)

### operadores_responsaveis

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `maquina_id` | `bigint` | não |  | FK → `maquinas.id` |
| `ordem_producao_id` | `bigint` | sim |  |  |
| `usuario_id` | `bigint` | não |  | FK → `usuarios.id` |
| `origem` | `nvarchar(12)` | não |  |  |
| `inicio` | `datetime` | não |  |  |
| `fim` | `datetime` | não |  |  |
| `encerrado_em` | `datetime` | sim |  |  |
| `definido_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `encerrado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `apontamento_id` | `bigint` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |

**Índices:** `ix_operadores_resp_maquina` (maquina_id, inicio) · `ix_operadores_resp_op` (ordem_producao_id, inicio) · `operadores_responsaveis_usuario_id_index` (usuario_id)

### ordens_producao

**Origem:** Protheus — sincronizada de `[ALUMBRAPRD].[CMT8F4_145045_PR_PD].[dbo].[SC2010]` (procedure `dbo.sp_sincronizar_ordens_producao`) · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `c2_filial` | `nvarchar(8)` | não | `''` |  |
| `c2_num` | `nvarchar(10)` | não |  |  |
| `c2_item` | `nvarchar(4)` | não | `''` |  |
| `c2_sequen` | `nvarchar(4)` | não | `''` |  |
| `numero` | `nvarchar(20)` | não |  |  |
| `c2_produto` | `nvarchar(30)` | não | `''` | código → `produtos_protheus.b1_cod` (sem FK) |
| `c2_local` | `nvarchar(4)` | não | `''` |  |
| `c2_cc` | `nvarchar(20)` | não | `''` | código → `centros_custo.ctt_custo` (sem FK) |
| `c2_um` | `nvarchar(2)` | não | `''` |  |
| `c2_quant` | `float(53)` | não | `'0'` |  |
| `c2_quje` | `float(53)` | não | `'0'` |  |
| `c2_perda` | `float(53)` | não | `'0'` |  |
| `c2_emissao` | `nchar(8)` | não | `''` |  |
| `c2_datpri` | `nchar(8)` | não | `''` |  |
| `c2_datprf` | `nchar(8)` | não | `''` |  |
| `c2_datrf` | `nchar(8)` | não | `''` |  |
| `c2_tpop` | `nchar(1)` | não | `''` |  |
| `c2_status` | `nchar(1)` | não | `''` |  |
| `c2_obs` | `nvarchar(120)` | não | `''` |  |
| `d_e_l_e_t_` | `nchar(1)` | não | `' '` |  |
| `r_e_c_n_o_` | `int` | sim |  |  |
| `status` | `nvarchar(20)` | não | `'aberta'` |  |
| `status_em` | `datetime` | sim |  |  |
| `sincronizado_em` | `datetime` | sim |  |  |
| `custo_meta` | `float(53)` | sim |  |  |
| `c2_roteiro` | `nvarchar(2)` | não | `''` |  |
| `c2_revisao` | `nvarchar(3)` | não | `''` |  |
| `quantidade_real` | `decimal(18,` | sim |  |  |
| `quantidade_perda` | `decimal(18,` | sim |  |  |
| `s_t_a_m_p_` | `datetime` | sim |  |  |
| `i_n_s_d_t_` | `datetime` | sim |  |  |

**Índices:** `ordens_producao_c2_filial_c2_num_c2_item_c2_sequen_unique` único (c2_filial, c2_num, c2_item, c2_sequen) · `ordens_producao_numero_index` (numero) · `ordens_producao_status_c2_datprf_index` (status, c2_datprf) · `ordens_producao_c2_produto_index` (c2_produto) · `ordens_producao_r_e_c_n_o__index` (r_e_c_n_o_) · `ix_ordens_producao_recno` (r_e_c_n_o_)

**Regras (CHECK, só no SQL Server):** `ck_ordens_producao_status`: `status IN ('aberta', 'andamento', 'fechada', 'parada')`

### ordens_servico

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `unidade` | `nvarchar(20)` | não |  |  |
| `solicitacao_id` | `bigint` | sim |  | FK → `solicitacoes_servico.id` |
| `plano_preventiva_id` | `bigint` | sim |  | FK → `os_planos_preventiva.id` |
| `prevista_para` | `date` | sim |  |  |
| `tipo` | `nvarchar(15)` | não |  |  |
| `maquina_id` | `bigint` | sim |  | FK → `maquinas.id` |
| `area_executante_id` | `bigint` | não |  | FK → `os_areas_executantes.id` |
| `centro_custo` | `nvarchar(20)` | sim |  | código → `centros_custo.ctt_custo` (sem FK) |
| `centro_custo_solicitante` | `nvarchar(120)` | sim |  |  |
| `prioridade` | `nvarchar(10)` | não |  |  |
| `maquina_parada` | `bit` | não | `'0'` |  |
| `descricao` | `nvarchar(2000)` | não |  |  |
| `solicitante_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `aprovado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `responsavel_id` | `bigint` | sim |  | FK → `os_mantenedores.id` |
| `status` | `nvarchar(20)` | não | `'aberta'` |  |
| `iniciada_em` | `datetime` | sim |  |  |
| `concluida_em` | `datetime` | sim |  |  |
| `solucao` | `nvarchar(2000)` | sim |  |  |
| `aceite_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `aceite_em` | `datetime` | sim |  |  |
| `aceite_observacao` | `nvarchar(500)` | sim |  |  |
| `cancelamento_motivo` | `nvarchar(500)` | sim |  |  |
| `ordem_producao_id` | `bigint` | sim |  | FK → `ordens_producao.id` |
| `apontamento_estado_id` | `bigint` | sim |  | FK → `apontamentos_estado.id` |
| `total_minutos` | `int` | não | `'0'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `titulo` | `nvarchar(120)` | sim |  |  |
| `avaliacao` | `nvarchar(10)` | sim |  |  |
| `risco_integridade` | `bit` | não | `'0'` |  |
| `automatica` | `bit` | não | `'0'` |  |
| `origem_iot` | `nvarchar(120)` | sim |  |  |
| `ferramenta_id` | `bigint` | sim |  | FK → `ferramentas.id` |
| `item_ti_id` | `bigint` | sim |  | FK → `ti_itens.id` |
| `ativo_manutencao_id` | `bigint` | sim |  | FK → `os_ativos.id` |
| `local_id` | `bigint` | sim |  | FK → `os_locais.id` |
| `ferramenta_molde_id` | `bigint` | sim |  | FK → `ferr_ferramentas.id` |
| `prazo_entrega` | `date` | sim |  |  |

**Índices:** `ux_ordens_servico_solicitacao` único (solicitacao_id) filtrado `WHERE solicitacao_id IS NOT NULL` (só SQL Server) · `ux_ordens_servico_plano_prevista` único (plano_preventiva_id, prevista_para) filtrado `WHERE plano_preventiva_id IS NOT NULL` (só SQL Server) · `ordens_servico_unidade_status_id_index` (unidade, status, id) · `ordens_servico_responsavel_id_status_index` (responsavel_id, status) · `ordens_servico_maquina_id_criado_em_index` (maquina_id, criado_em) · `ordens_servico_status_prevista_para_index` (status, prevista_para) · `ordens_servico_solicitante_id_index` (solicitante_id) · `ordens_servico_ferramenta_id_index` (ferramenta_id) · `ordens_servico_item_ti_id_index` (item_ti_id) · `ordens_servico_ativo_manutencao_id_index` (ativo_manutencao_id) · `ordens_servico_local_id_index` (local_id)

**Regras (CHECK, só no SQL Server):** `ck_ordens_servico_unidade`: `unidade IN ('manutencao', 'tecnologia', 'ferramentaria')` · `ck_ordens_servico_tipo`: `tipo IN ('corretiva', 'preventiva', 'servico_geral', 'troca_formacao', 'andamento')` · `ck_ordens_servico_prioridade`: `prioridade IN ('baixa', 'media', 'alta', 'urgente')` · `ck_ordens_servico_status`: `status IN ('aberta', 'em_execucao', 'aguardando_material', 'concluida', 'encerrada', 'cancelada', 'aguard_solicitante')` · `ck_ordens_servico_total_minutos`: `total_minutos >= 0` · `ck_ordens_servico_avaliacao`: `avaliacao IS NULL OR avaliacao IN ('excelente', 'boa', 'ruim')`

### os_apontamentos_horas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `ordem_servico_id` | `bigint` | não |  | FK → `ordens_servico.id` |
| `mantenedor_id` | `bigint` | não |  | FK → `os_mantenedores.id` |
| `inicio` | `datetime` | não |  |  |
| `fim` | `datetime` | sim |  |  |
| `minutos_normais` | `int` | sim |  |  |
| `minutos_extras` | `int` | sim |  |  |
| `descricao` | `nvarchar(1000)` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `ordem_componente_id` | `bigint` | sim |  | FK → `os_ordem_componentes.id` |
| `ferr_lote_id` | `bigint` | sim |  | FK → `ferr_lotes.id` |

**Índices:** `ux_os_apontamentos_horas_aberto` único (mantenedor_id) filtrado `WHERE fim IS NULL` (só SQL Server) · `os_apontamentos_horas_ordem_servico_id_inicio_index` (ordem_servico_id, inicio) · `os_apontamentos_horas_mantenedor_id_inicio_index` (mantenedor_id, inicio) · `os_apontamentos_horas_inicio_index` (inicio) · `os_apontamentos_horas_ordem_componente_id_index` (ordem_componente_id)

**Regras (CHECK, só no SQL Server):** `ck_os_apontamentos_horas_periodo`: `fim IS NULL OR fim >= inicio` · `ck_os_apontamentos_horas_minutos`: `(minutos_normais IS NULL OR minutos_normais >= 0) AND (minutos_extras IS NULL OR minutos_extras >= 0)`

### os_areas_executantes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `unidade` | `nvarchar(20)` | não | `'manutencao'` |  |
| `codigo` | `nvarchar(20)` | não |  |  |
| `nome` | `nvarchar(80)` | não |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `meta_atendimento_min` | `int` | sim |  |  |
| `meta_reparo_min` | `int` | sim |  |  |
| `escalar_diretor_atendimento_min` | `int` | sim |  |  |
| `escalar_diretor_reparo_min` | `int` | sim |  |  |
| `tocar_so_maquina_parada` | `bit` | não | `'1'` |  |

**Índices:** `os_areas_executantes_codigo_unique` único (codigo) · `os_areas_executantes_unidade_index` (unidade)

**Regras (CHECK, só no SQL Server):** `ck_os_areas_executantes_unidade`: `unidade IN ('manutencao', 'tecnologia', 'ferramentaria', 'ambos')`

### os_assinaturas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `ordem_servico_id` | `bigint` | não |  | FK → `ordens_servico.id` |
| `assinado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `registrado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `nome_assinante` | `nvarchar(120)` | sim |  |  |
| `avaliacao` | `nvarchar(10)` | não |  |  |
| `imagem_png` | `nvarchar(max)` | não |  |  |
| `criado_em` | `datetime` | sim |  |  |

**Índices:** `os_assinaturas_ordem_servico_id_index` (ordem_servico_id)

### os_ativos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `unidade` | `nvarchar(20)` | não | `'manutencao'` |  |
| `codigo` | `nvarchar(30)` | não |  |  |
| `descricao` | `nvarchar(150)` | não |  |  |
| `tipo` | `nvarchar(60)` | sim |  |  |
| `local` | `nvarchar(120)` | sim |  |  |
| `centro_custo` | `nvarchar(20)` | sim |  |  |
| `marca_modelo` | `nvarchar(100)` | sim |  |  |
| `numero_serie` | `nvarchar(60)` | sim |  |  |
| `observacao` | `nvarchar(500)` | sim |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `local_id` | `bigint` | sim |  | FK → `os_locais.id` |

**Índices:** `os_ativos_codigo_unique` único (codigo) · `os_ativos_unidade_index` (unidade) · `os_ativos_tipo_index` (tipo) · `os_ativos_local_id_index` (local_id)

### os_checklist

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `ordem_servico_id` | `bigint` | não |  | FK → `ordens_servico.id` |
| `plano_item_id` | `bigint` | sim |  | FK → `os_planos_itens.id` |
| `ordem` | `smallint` | não | `'0'` |  |
| `descricao` | `nvarchar(300)` | não |  |  |
| `resposta` | `nvarchar(3)` | sim |  |  |
| `observacao` | `nvarchar(300)` | sim |  |  |
| `respondido_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `respondido_em` | `datetime` | sim |  |  |

**Índices:** `os_checklist_ordem_servico_id_ordem_index` (ordem_servico_id, ordem)

**Regras (CHECK, só no SQL Server):** `ck_os_checklist_resposta`: `resposta IS NULL OR resposta IN ('ok', 'nok', 'na')`

### os_componentes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `unidade` | `nvarchar(20)` | não | `'manutencao'` |  |
| `codigo` | `nvarchar(30)` | não |  |  |
| `descricao` | `nvarchar(150)` | não |  |  |
| `maquina_id` | `bigint` | sim |  | FK → `maquinas.id` |
| `observacao` | `nvarchar(500)` | sim |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `os_componentes_codigo_unique` único (codigo) · `os_componentes_maquina_id_index` (maquina_id) · `os_componentes_unidade_index` (unidade)

### os_escalonamento_cientes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `escalonamento_id` | `bigint` | não |  | FK → `os_escalonamentos.id` |
| `usuario_id` | `bigint` | não |  | FK → `usuarios.id` |
| `origem` | `nvarchar(10)` | não |  |  |
| `ciente_em` | `datetime` | não |  |  |

**Índices:** `os_escalonamento_cientes_escalonamento_id_usuario_id_unique` único (escalonamento_id, usuario_id)

### os_escalonamentos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `tipo` | `nvarchar(12)` | não |  |  |
| `nivel` | `nvarchar(10)` | não |  |  |
| `solicitacao_id` | `bigint` | sim |  | FK → `solicitacoes_servico.id` |
| `ordem_servico_id` | `bigint` | sim |  | FK → `ordens_servico.id` |
| `area_executante_id` | `bigint` | sim |  |  |
| `chave` | `nvarchar(60)` | não |  |  |
| `contagem_desde` | `datetime` | sim |  |  |
| `limite_min` | `int` | sim |  |  |
| `avisado_em` | `datetime` | não |  |  |
| `resolvido_em` | `datetime` | sim |  |  |
| `motivo_resolvido` | `nvarchar(120)` | sim |  |  |

**Índices:** `os_escalonamentos_chave_unique` único (chave) · `os_escalonamentos_nivel_resolvido_em_index` (nivel, resolvido_em)

### os_estoque_itens

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `ordem_servico_id` | `bigint` | não |  | FK → `ordens_servico.id` |
| `produto_id` | `bigint` | não |  | FK → `estoque_produtos.id` |
| `quantidade` | `int` | não |  |  |
| `valor_unitario` | `decimal(14,` | sim |  |  |
| `movimento_saida_id` | `bigint` | sim |  | FK → `estoque_movimentacoes.id` |
| `movimento_devolucao_id` | `bigint` | sim |  | FK → `estoque_movimentacoes.id` |
| `removido_em` | `datetime` | sim |  |  |
| `removido_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `motivo_remocao` | `nvarchar(200)` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `os_estoque_itens_ordem_servico_id_removido_em_index` (ordem_servico_id, removido_em) · `os_estoque_itens_produto_id_index` (produto_id)

### os_ferramentas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `unidade` | `nvarchar(20)` | não | `'manutencao'` |  |
| `codigo` | `nvarchar(30)` | não |  |  |
| `descricao` | `nvarchar(150)` | não |  |  |
| `marca_modelo` | `nvarchar(100)` | sim |  |  |
| `numero_serie` | `nvarchar(60)` | sim |  |  |
| `mantenedor_id` | `bigint` | sim |  | FK → `os_mantenedores.id` |
| `atribuida_em` | `datetime` | sim |  |  |
| `observacao` | `nvarchar(500)` | sim |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `os_ferramentas_codigo_unique` único (codigo) · `os_ferramentas_unidade_index` (unidade) · `os_ferramentas_mantenedor_id_ativo_index` (mantenedor_id, ativo)

**Regras (CHECK, só no SQL Server):** `ck_os_ferramentas_unidade`: `unidade IN ('manutencao', 'tecnologia', 'ferramentaria', 'ambos')`

### os_ferramentas_atributos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `ferramenta_id` | `bigint` | não |  | FK → `os_ferramentas.id` |
| `nome` | `nvarchar(60)` | não |  |  |
| `valor` | `nvarchar(255)` | sim |  |  |
| `ordem` | `smallint` | não | `'0'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `os_ferramentas_atributos_ferramenta_id_ordem_index` (ferramenta_id, ordem) · `os_ferramentas_atributos_nome_index` (nome)

### os_historico

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `ordem_servico_id` | `bigint` | sim |  | FK → `ordens_servico.id` |
| `solicitacao_id` | `bigint` | sim |  | FK → `solicitacoes_servico.id` |
| `acao` | `nvarchar(30)` | não |  |  |
| `status_anterior` | `nvarchar(20)` | sim |  |  |
| `status_novo` | `nvarchar(20)` | sim |  |  |
| `observacao` | `nvarchar(1000)` | sim |  |  |
| `usuario_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `criado_em` | `datetime` | sim |  |  |

**Índices:** `os_historico_ordem_servico_id_id_index` (ordem_servico_id, id) · `os_historico_solicitacao_id_id_index` (solicitacao_id, id)

**Regras (CHECK, só no SQL Server):** `ck_os_historico_origem`: `ordem_servico_id IS NOT NULL OR solicitacao_id IS NOT NULL`

### os_interacao_anexos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `interacao_id` | `bigint` | não |  | FK → `os_interacoes.id` |
| `nome` | `nvarchar(200)` | não |  |  |
| `caminho` | `nvarchar(300)` | não |  |  |
| `mime` | `nvarchar(120)` | sim |  |  |
| `tamanho` | `int` | não | `'0'` |  |
| `criado_em` | `datetime` | sim |  |  |

**Índices:** `os_interacao_anexos_interacao_id_index` (interacao_id)

### os_interacoes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `ordem_servico_id` | `bigint` | não |  | FK → `ordens_servico.id` |
| `usuario_id` | `bigint` | não |  | FK → `usuarios.id` |
| `texto` | `nvarchar(4000)` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |

**Índices:** `os_interacoes_ordem_servico_id_id_index` (ordem_servico_id, id)

### os_justificativas_setor

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `unidade` | `nvarchar(20)` | não |  |  |
| `centro_custo` | `nvarchar(120)` | não |  |  |
| `competencia` | `date` | não |  |  |
| `texto` | `nvarchar(1000)` | não |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `os_justificativas_setor_unidade_centro_custo_competencia_unique` único (unidade, centro_custo, competencia)

**Regras (CHECK, só no SQL Server):** `ck_os_justificativas_setor_unidade`: `unidade IN ('manutencao', 'tecnologia', 'ferramentaria', 'ambos')` · `ck_os_justificativas_setor_competencia`: `DAY(competencia) = 1`

### os_locais

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `unidade` | `nvarchar(20)` | não | `'manutencao'` |  |
| `codigo` | `nvarchar(30)` | não |  |  |
| `nome` | `nvarchar(120)` | não |  |  |
| `tipo` | `nvarchar(60)` | sim |  |  |
| `edificacao_id` | `bigint` | sim |  | FK → `edificacoes.id` |
| `andar` | `nvarchar(30)` | sim |  |  |
| `centro_custo` | `nvarchar(20)` | sim |  |  |
| `observacao` | `nvarchar(500)` | sim |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `os_locais_codigo_unique` único (codigo) · `os_locais_edificacao_id_index` (edificacao_id) · `os_locais_unidade_index` (unidade) · `os_locais_tipo_index` (tipo)

**Regras (CHECK, só no SQL Server):** `ck_os_locais_unidade`: `unidade IN ('manutencao', 'tecnologia', 'ferramentaria', 'ambos')`

### os_mantenedor_areas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `mantenedor_id` | `bigint` | não |  | FK → `os_mantenedores.id` |
| `area_executante_id` | `bigint` | não |  | FK → `os_areas_executantes.id` |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `os_mantenedor_areas_mantenedor_id_area_executante_id_unique` único (mantenedor_id, area_executante_id) · `os_mantenedor_areas_area_executante_id_index` (area_executante_id)

### os_mantenedores

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `unidade` | `nvarchar(20)` | não | `'manutencao'` |  |
| `usuario_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `nome` | `nvarchar(120)` | não |  |  |
| `matricula` | `nvarchar(20)` | sim |  |  |
| `area_executante_id` | `bigint` | sim |  | FK → `os_areas_executantes.id` |
| `centro_custo` | `nvarchar(20)` | sim |  | código → `centros_custo.ctt_custo` (sem FK) |
| `jornada_inicio` | `nvarchar(5)` | não | `'07:00'` |  |
| `jornada_fim` | `nvarchar(5)` | não | `'17:00'` |  |
| `intervalo_min` | `smallint` | não | `'60'` |  |
| `dias_semana` | `nvarchar(7)` | não | `'12345'` |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `calendario_id` | `bigint` | sim |  | FK → `calendarios.id` |
| `horarios_semana` | `nvarchar(200)` | sim |  |  |
| `turnos_semana` | `nvarchar(max)` | sim |  |  |
| `tipo_hora` | `nvarchar(10)` | não | `'homem'` |  |

**Índices:** `ux_os_mantenedores_usuario` único (usuario_id) filtrado `WHERE usuario_id IS NOT NULL` (só SQL Server) · `os_mantenedores_unidade_index` (unidade) · `os_mantenedores_area_executante_id_index` (area_executante_id)

**Regras (CHECK, só no SQL Server):** `ck_os_mantenedores_unidade`: `unidade IN ('manutencao', 'tecnologia', 'ferramentaria', 'ambos')` · `ck_os_mantenedores_jornada`: `jornada_inicio LIKE '[0-2][0-9]:[0-5][0-9]' AND jornada_fim LIKE '[0-2][0-9]:[0-5][0-9]'` · `ck_os_mantenedores_dias_semana`: `dias_semana NOT LIKE '%[^1-7]%'` · `ck_os_mantenedores_intervalo`: `intervalo_min >= 0`

### os_materiais

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `ordem_servico_id` | `bigint` | não |  | FK → `ordens_servico.id` |
| `produto_codigo` | `nvarchar(30)` | sim |  | código → `produtos_protheus.b1_cod` (sem FK) |
| `descricao` | `nvarchar(200)` | não |  |  |
| `quantidade` | `decimal(14,` | sim |  |  |
| `um` | `nvarchar(4)` | sim |  |  |
| `status` | `nvarchar(12)` | não | `'requisitado'` |  |
| `solicitacao_compra` | `nvarchar(30)` | sim |  |  |
| `custo_unitario` | `decimal(18,` | sim |  |  |
| `observacao` | `nvarchar(500)` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `os_materiais_status_id_index` (status, id) · `os_materiais_ordem_servico_id_index` (ordem_servico_id)

**Regras (CHECK, só no SQL Server):** `ck_os_materiais_status`: `status IN ('requisitado', 'disponivel', 'em_compra', 'recebido', 'entregue', 'cancelado')` · `ck_os_materiais_quantidade`: `quantidade > 0` · `ck_os_materiais_custo`: `custo_unitario IS NULL OR custo_unitario >= 0`

### os_ordem_componentes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `ordem_servico_id` | `bigint` | não |  | FK → `ordens_servico.id` |
| `componente_id` | `bigint` | não |  | FK → `os_componentes.id` |
| `prioridade` | `nvarchar(10)` | não | `'media'` |  |
| `prazo` | `date` | sim |  |  |
| `percentual` | `tinyint` | não | `'0'` |  |
| `situacao` | `nvarchar(12)` | não | `'andamento'` |  |
| `concluido_em` | `datetime` | sim |  |  |
| `cancelamento_motivo` | `nvarchar(500)` | sim |  |  |
| `observacao` | `nvarchar(500)` | sim |  |  |
| `excluido_em` | `datetime` | sim |  |  |
| `excluido_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `os_ordem_componentes_ordem_servico_id_index` (ordem_servico_id) · `os_ordem_componentes_situacao_prazo_index` (situacao, prazo)

### os_ordem_mantenedores

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `ordem_servico_id` | `bigint` | não |  | FK → `ordens_servico.id` |
| `mantenedor_id` | `bigint` | não |  | FK → `os_mantenedores.id` |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `os_ordem_mantenedores_ordem_servico_id_mantenedor_id_unique` único (ordem_servico_id, mantenedor_id) · `os_ordem_mantenedores_mantenedor_id_ordem_servico_id_index` (mantenedor_id, ordem_servico_id)

### os_plano_preventiva_responsaveis

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `plano_preventiva_id` | `bigint` | não |  | FK → `os_planos_preventiva.id` |
| `mantenedor_id` | `bigint` | não |  | FK → `os_mantenedores.id` |
| `ordem` | `smallint` | não | `'0'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `uq_plano_prev_resp` único (plano_preventiva_id, mantenedor_id) · `os_plano_preventiva_responsaveis_mantenedor_id_index` (mantenedor_id)

### os_planos_itens

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `plano_preventiva_id` | `bigint` | não |  | FK → `os_planos_preventiva.id` |
| `ordem` | `smallint` | não | `'0'` |  |
| `descricao` | `nvarchar(300)` | não |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `os_planos_itens_plano_preventiva_id_ordem_index` (plano_preventiva_id, ordem)

### os_planos_preventiva

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `unidade` | `nvarchar(20)` | não | `'manutencao'` |  |
| `codigo` | `nvarchar(20)` | não |  |  |
| `descricao` | `nvarchar(200)` | não |  |  |
| `maquina_id` | `bigint` | sim |  | FK → `maquinas.id` |
| `area_executante_id` | `bigint` | não |  | FK → `os_areas_executantes.id` |
| `responsavel_id` | `bigint` | sim |  | FK → `os_mantenedores.id` |
| `prioridade` | `nvarchar(10)` | não | `'media'` |  |
| `periodicidade` | `nvarchar(10)` | não |  |  |
| `meses` | `nvarchar(12)` | não | `'111111111111'` |  |
| `dia_mes` | `smallint` | não | `'1'` |  |
| `proxima_em` | `date` | sim |  |  |
| `antecedencia_dias` | `smallint` | não | `'7'` |  |
| `duracao_prevista_min` | `int` | sim |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `excluido_em` | `datetime` | sim |  |  |
| `excluido_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `centro_custo` | `nvarchar(20)` | sim |  |  |

**Índices:** `os_planos_preventiva_codigo_unique` único (codigo) · `os_planos_preventiva_unidade_index` (unidade) · `os_planos_preventiva_ativo_proxima_em_index` (ativo, proxima_em) · `os_planos_preventiva_maquina_id_index` (maquina_id)

**Regras (CHECK, só no SQL Server):** `ck_os_planos_preventiva_unidade`: `unidade IN ('manutencao', 'tecnologia', 'ferramentaria', 'ambos')` · `ck_os_planos_preventiva_prioridade`: `prioridade IN ('baixa', 'media', 'alta', 'urgente')` · `ck_os_planos_preventiva_periodicidade`: `periodicidade IN ('semanal', 'quinzenal', 'meses')` · `ck_os_planos_preventiva_meses`: `LEN(meses) = 12 AND meses NOT LIKE '%[^01]%'` · `ck_os_planos_preventiva_dia_mes`: `dia_mes BETWEEN 1 AND 31` · `ck_os_planos_preventiva_antecedencia`: `antecedencia_dias >= 0` · `ck_os_planos_preventiva_duracao`: `duracao_prevista_min IS NULL OR duracao_prevista_min > 0`

### os_recusas_aplicativo

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `solicitacao_id` | `bigint` | não |  | FK → `solicitacoes_servico.id` |
| `usuario_id` | `bigint` | não |  | FK → `usuarios.id` |
| `criado_em` | `datetime` | sim |  |  |

**Índices:** `os_recusas_aplicativo_solicitacao_id_usuario_id_unique` único (solicitacao_id, usuario_id)

### os_sugestoes_descricao

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `unidade` | `nvarchar(20)` | não | `'manutencao'` |  |
| `texto` | `nvarchar(200)` | não |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `maquina_id` | `bigint` | sim |  | FK → `maquinas.id` |
| `local_id` | `bigint` | sim |  | FK → `os_locais.id` |

**Índices:** `os_sugestoes_descricao_unidade_index` (unidade) · `os_sugestoes_descricao_maquina_id_index` (maquina_id) · `os_sugestoes_descricao_local_id_index` (local_id)

**Regras (CHECK, só no SQL Server):** `ck_os_sugestoes_descricao_unidade`: `unidade IN ('manutencao', 'tecnologia', 'ferramentaria', 'ambos')`

### paradas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `maquina_id` | `bigint` | não |  | FK → `maquinas.id` |
| `motivo_id` | `bigint` | sim |  | FK → `motivos_parada.id` |
| `inicio` | `datetime` | não |  |  |
| `fim` | `datetime` | sim |  |  |
| `observacao` | `nvarchar(500)` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `paradas_maquina_id_inicio_index` (maquina_id, inicio)

**Regras (CHECK, só no SQL Server):** `ck_paradas_periodo`: `fim IS NULL OR fim > inicio`

### pedidos_compra

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `unidade` | `nvarchar(20)` | não |  |  |
| `solicitacao_material_id` | `bigint` | sim |  | FK → `solicitacoes_material.id` |
| `ordem_servico_id` | `bigint` | sim |  | FK → `ordens_servico.id` |
| `filial` | `nvarchar(8)` | não | `''` |  |
| `centro_custo_origem` | `nvarchar(20)` | não |  |  |
| `centro_custo_destino` | `nvarchar(20)` | não |  |  |
| `observacao` | `nvarchar(500)` | sim |  |  |
| `status` | `nvarchar(25)` | não | `'aguardando_protheus'` |  |
| `numero_pedido` | `nvarchar(10)` | sim |  |  |
| `mensagem` | `nvarchar(1000)` | sim |  |  |
| `integrado_em` | `datetime` | sim |  |  |
| `aprovador` | `nvarchar(120)` | sim |  |  |
| `aprovado_em` | `datetime` | sim |  |  |
| `concluido_em` | `datetime` | sim |  |  |
| `valor_total` | `decimal(18,` | sim |  |  |
| `consultado_em` | `datetime` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `tipo` | `nvarchar(12)` | não | `'pedido'` |  |

**Índices:** `pedidos_compra_solicitacao_material_id_id_index` (solicitacao_material_id, id) · `pedidos_compra_ordem_servico_id_id_index` (ordem_servico_id, id) · `pedidos_compra_status_id_index` (status, id)

**Regras (CHECK, só no SQL Server):** `ck_pedidos_compra_unidade`: `unidade IN ('manutencao', 'tecnologia', 'ferramentaria')` · `ck_pedidos_compra_status`: `status IN ('aguardando_protheus', 'aguardando_aprovacao', 'aprovado', 'concluido', 'reprovado', 'erro', 'cancelado')` · `ck_pedidos_compra_origem`: `solicitacao_material_id IS NOT NULL OR ordem_servico_id IS NOT NULL` · `ck_pedidos_compra_tipo`: `tipo IN ('pedido', 'solicitacao')`

### pedidos_compra_aprovacoes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `cr_filial` | `nvarchar(8)` | não | `''` |  |
| `cr_num` | `nvarchar(50)` | não | `''` |  |
| `cr_tipo` | `nvarchar(2)` | não | `''` |  |
| `cr_nivel` | `nvarchar(2)` | não | `''` |  |
| `cr_user` | `nvarchar(10)` | não | `''` |  |
| `cr_aprov` | `nvarchar(10)` | não | `''` |  |
| `cr_grupo` | `nvarchar(10)` | não | `''` |  |
| `cr_status` | `nvarchar(2)` | não | `''` |  |
| `cr_emissao` | `nchar(8)` | não | `''` |  |
| `cr_datalib` | `nchar(8)` | não | `''` |  |
| `cr_total` | `float(53)` | não | `'0'` |  |
| `cr_userlib` | `nvarchar(10)` | não | `''` |  |
| `aprovador_nome` | `nvarchar(60)` | não | `''` |  |
| `s_t_a_m_p_` | `datetime` | sim |  |  |
| `i_n_s_d_t_` | `datetime` | sim |  |  |
| `r_e_c_n_o_` | `int` | não |  |  |
| `sincronizado_em` | `datetime` | sim |  |  |

**Índices:** `pedidos_compra_aprovacoes_r_e_c_n_o__unique` único (r_e_c_n_o_) · `pedidos_compra_aprovacoes_cr_num_cr_filial_index` (cr_num, cr_filial) · `pedidos_compra_aprovacoes_cr_status_cr_aprov_index` (cr_status, cr_aprov)

### pedidos_compra_itens

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `pedido_compra_id` | `bigint` | não |  | FK → `pedidos_compra.id` |
| `solicitacao_material_item_id` | `bigint` | sim |  | FK → `solicitacoes_material_itens.id` |
| `item` | `nvarchar(4)` | não |  |  |
| `produto_codigo` | `nvarchar(30)` | não |  |  |
| `produto_descricao` | `nvarchar(120)` | não | `''` |  |
| `um` | `nvarchar(4)` | não | `''` |  |
| `quantidade` | `decimal(14,` | sim |  |  |
| `observacao` | `nvarchar(250)` | sim |  |  |
| `valor_unitario` | `decimal(18,` | sim |  |  |
| `valor_total` | `decimal(18,` | sim |  |  |
| `quantidade_entregue` | `decimal(14,` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `pedido_gerado` | `nvarchar(10)` | sim |  |  |

**Índices:** `pedidos_compra_itens_pedido_compra_id_id_index` (pedido_compra_id, id) · `pedidos_compra_itens_solicitacao_material_item_id_index` (solicitacao_material_item_id)

**Regras (CHECK, só no SQL Server):** `ck_pedidos_compra_itens_quantidade`: `quantidade > 0`

### pedidos_compra_protheus

**Origem:** Protheus — sincronizada de `[ALUMBRAPRD].[CMT8F4_145045_PR_PD].[dbo].[SC7010] + [SCR010]` (procedure `dbo.sp_sincronizar_pedidos_compra`) · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `c7_filial` | `nvarchar(8)` | não | `''` |  |
| `c7_tipo` | `nchar(1)` | não | `''` |  |
| `c7_num` | `nvarchar(10)` | não | `''` |  |
| `c7_item` | `nvarchar(4)` | não | `''` |  |
| `c7_produto` | `nvarchar(30)` | não | `''` |  |
| `c7_descri` | `nvarchar(60)` | não | `''` |  |
| `c7_um` | `nvarchar(2)` | não | `''` |  |
| `c7_quant` | `float(53)` | não | `'0'` |  |
| `c7_preco` | `float(53)` | não | `'0'` |  |
| `c7_total` | `float(53)` | não | `'0'` |  |
| `c7_quje` | `float(53)` | não | `'0'` |  |
| `c7_emissao` | `nchar(8)` | não | `''` |  |
| `c7_datprf` | `nchar(8)` | não | `''` |  |
| `c7_fornece` | `nvarchar(10)` | não | `''` |  |
| `c7_loja` | `nvarchar(4)` | não | `''` |  |
| `c7_cond` | `nvarchar(3)` | não | `''` |  |
| `c7_cc` | `nvarchar(20)` | não | `''` |  |
| `c7_local` | `nvarchar(4)` | não | `''` |  |
| `c7_obs` | `nvarchar(120)` | não | `''` |  |
| `c7_numsc` | `nvarchar(10)` | não | `''` |  |
| `c7_conapro` | `nchar(1)` | não | `''` |  |
| `c7_aprov` | `nvarchar(10)` | não | `''` |  |
| `c7_residuo` | `nchar(1)` | não | `''` |  |
| `c7_encer` | `nchar(1)` | não | `''` |  |
| `c7_user` | `nvarchar(10)` | não | `''` |  |
| `c7_contato` | `nvarchar(30)` | não | `''` |  |
| `c7_moeda` | `int` | não | `'1'` |  |
| `c7_vldesc` | `float(53)` | não | `'0'` |  |
| `c7_valipi` | `float(53)` | não | `'0'` |  |
| `fornecedor_id` | `bigint` | sim |  |  |
| `s_t_a_m_p_` | `datetime` | sim |  |  |
| `i_n_s_d_t_` | `datetime` | sim |  |  |
| `r_e_c_n_o_` | `int` | não |  |  |
| `sincronizado_em` | `datetime` | sim |  |  |
| `c7_xccori` | `nvarchar(20)` | sim |  |  |
| `c7_cc_des` | `nvarchar(20)` | sim |  |  |
| `comprador_nome` | `nvarchar(60)` | sim |  |  |

**Índices:** `pedidos_compra_protheus_r_e_c_n_o__unique` único (r_e_c_n_o_) · `pedidos_compra_protheus_c7_num_c7_filial_index` (c7_num, c7_filial) · `pedidos_compra_protheus_c7_emissao_index` (c7_emissao) · `pedidos_compra_protheus_c7_datprf_index` (c7_datprf) · `pedidos_compra_protheus_c7_fornece_c7_loja_index` (c7_fornece, c7_loja) · `pedidos_compra_protheus_fornecedor_id_index` (fornecedor_id) · `pedidos_compra_protheus_c7_cc_index` (c7_cc) · `pedidos_compra_protheus_c7_cc_des_index` (c7_cc_des)

### pedidos_venda

**Origem:** Protheus — sincronizada de `[ALUMBRAPRD].[CMT8F4_145045_PR_PD].[dbo].[SC5010] + [SC6010]` (procedure `dbo.sp_sincronizar_pedidos_venda`) · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `c5_filial` | `nvarchar(8)` | não | `''` |  |
| `c5_num` | `nvarchar(10)` | não | `''` |  |
| `c5_tipo` | `nchar(1)` | não | `''` |  |
| `c5_cliente` | `nvarchar(10)` | não | `''` |  |
| `c5_lojacli` | `nvarchar(4)` | não | `''` |  |
| `cliente_nome` | `nvarchar(60)` | não | `''` |  |
| `c5_condpag` | `nvarchar(3)` | não | `''` |  |
| `c5_emissao` | `nchar(8)` | não | `''` |  |
| `c5_vend1` | `nvarchar(10)` | não | `''` |  |
| `c5_transp` | `nvarchar(10)` | não | `''` |  |
| `c5_nota` | `nvarchar(9)` | não | `''` |  |
| `c5_serie` | `nvarchar(3)` | não | `''` |  |
| `c5_liberok` | `nchar(1)` | não | `''` |  |
| `c6_item` | `nvarchar(4)` | não | `''` |  |
| `c6_produto` | `nvarchar(30)` | não | `''` |  |
| `c6_descri` | `nvarchar(60)` | não | `''` |  |
| `c6_um` | `nvarchar(2)` | não | `''` |  |
| `c6_qtdven` | `float(53)` | não | `'0'` |  |
| `c6_prcven` | `float(53)` | não | `'0'` |  |
| `c6_valor` | `float(53)` | não | `'0'` |  |
| `c6_qtdent` | `float(53)` | não | `'0'` |  |
| `c6_entreg` | `nchar(8)` | não | `''` |  |
| `c6_tes` | `nvarchar(3)` | não | `''` |  |
| `c6_local` | `nvarchar(4)` | não | `''` |  |
| `c6_nota` | `nvarchar(9)` | não | `''` |  |
| `c6_serie` | `nvarchar(3)` | não | `''` |  |
| `c6_datfat` | `nchar(8)` | não | `''` |  |
| `c6_blq` | `nvarchar(2)` | não | `''` |  |
| `c6_numop` | `nvarchar(10)` | não | `''` |  |
| `c6_itemop` | `nvarchar(4)` | não | `''` |  |
| `c6_pedcli` | `nvarchar(20)` | não | `''` |  |
| `situacao` | `nvarchar(12)` | não | `'aberto'` |  |
| `c5_recno` | `int` | sim |  |  |
| `r_e_c_n_o_` | `int` | não |  |  |
| `sincronizado_em` | `datetime` | sim |  |  |
| `cliente_id` | `bigint` | sim |  |  |
| `c6_oper` | `nvarchar(2)` | não | `''` |  |
| `c5_xstex` | `nvarchar(3)` | não | `''` |  |
| `c5_xdtax` | `nchar(8)` | não | `''` |  |
| `c5_xdtal` | `nchar(8)` | não | `''` |  |
| `c5_xdtex` | `nchar(8)` | não | `''` |  |
| `c5_xdtec` | `nchar(8)` | não | `''` |  |
| `c5_xdtat` | `nchar(8)` | não | `''` |  |
| `c5_xdtaf` | `nchar(8)` | não | `''` |  |
| `c5_xdtft` | `nchar(8)` | não | `''` |  |
| `c5_xdt996` | `nchar(8)` | não | `''` |  |

**Índices:** `pedidos_venda_r_e_c_n_o__unique` único (r_e_c_n_o_) · `pedidos_venda_c5_num_c5_filial_index` (c5_num, c5_filial) · `pedidos_venda_c6_produto_index` (c6_produto) · `pedidos_venda_situacao_c6_entreg_index` (situacao, c6_entreg) · `pedidos_venda_c5_cliente_index` (c5_cliente) · `pedidos_venda_cliente_id_index` (cliente_id)

### pedidos_venda_etapas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `c5_filial` | `nvarchar(8)` | não | `''` |  |
| `c5_num` | `nvarchar(10)` | não | `''` |  |
| `c5_cliente` | `nvarchar(10)` | não | `''` |  |
| `c5_lojacli` | `nvarchar(4)` | não | `''` |  |
| `cliente_nome` | `nvarchar(60)` | não | `''` |  |
| `c5_emissao` | `nchar(8)` | não | `''` |  |
| `etapa` | `nvarchar(30)` | sim |  |  |
| `etapa_desde` | `datetime` | sim |  |  |
| `parcial` | `bit` | não | `'0'` |  |
| `valor_total` | `float(53)` | não | `'0'` |  |
| `valor_saldo` | `float(53)` | não | `'0'` |  |
| `valor_faturado` | `float(53)` | não | `'0'` |  |
| `entrega_prevista` | `nchar(8)` | não | `''` |  |
| `faturado_em` | `nchar(8)` | não | `''` |  |
| `calculado_em` | `datetime` | sim |  |  |
| `status_protheus` | `nvarchar(3)` | não | `''` |  |
| `dt_ax` | `nchar(8)` | não | `''` |  |
| `dt_al` | `nchar(8)` | não | `''` |  |
| `dt_ex` | `nchar(8)` | não | `''` |  |
| `dt_ec` | `nchar(8)` | não | `''` |  |
| `dt_at` | `nchar(8)` | não | `''` |  |
| `dt_af` | `nchar(8)` | não | `''` |  |
| `dt_ft` | `nchar(8)` | não | `''` |  |
| `dt_996` | `nchar(8)` | não | `''` |  |

**Índices:** `pedidos_venda_etapas_c5_filial_c5_num_unique` único (c5_filial, c5_num) · `pedidos_venda_etapas_c5_num_index` (c5_num) · `pedidos_venda_etapas_etapa_entrega_prevista_index` (etapa, entrega_prevista) · `pedidos_venda_etapas_faturado_em_index` (faturado_em)

### pedidos_venda_etapas_vistas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `c5_filial` | `nvarchar(8)` | não | `''` |  |
| `c5_num` | `nvarchar(10)` | não | `''` |  |
| `c6_item` | `nvarchar(4)` | não | `''` |  |
| `etapa` | `nvarchar(30)` | não |  |  |
| `primeira_vez` | `datetime` | não |  |  |
| `ultima_vez` | `datetime` | não |  |  |

**Índices:** `pedidos_venda_etapas_vistas_c5_num_c5_filial_c6_item_etapa_unique` único (c5_num, c5_filial, c6_item, etapa)

### pedidos_venda_liberacoes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `c9_filial` | `nvarchar(8)` | não | `''` |  |
| `c9_pedido` | `nvarchar(10)` | não | `''` |  |
| `c9_item` | `nvarchar(4)` | não | `''` |  |
| `c9_sequen` | `nvarchar(3)` | não | `''` |  |
| `c9_produto` | `nvarchar(30)` | não | `''` |  |
| `c9_qtdlib` | `float(53)` | não | `'0'` |  |
| `c9_prcven` | `float(53)` | não | `'0'` |  |
| `c9_datalib` | `nchar(8)` | não | `''` |  |
| `c9_blest` | `nvarchar(2)` | não | `''` |  |
| `c9_blcred` | `nvarchar(2)` | não | `''` |  |
| `c9_nfiscal` | `nvarchar(9)` | não | `''` |  |
| `c9_serienf` | `nvarchar(3)` | não | `''` |  |
| `extras` | `nvarchar(max)` | sim |  |  |
| `c5_emissao` | `nchar(8)` | não | `''` |  |
| `r_e_c_n_o_` | `int` | não |  |  |
| `sincronizado_em` | `datetime` | sim |  |  |
| `c9_blwms` | `nvarchar(2)` | não | `''` |  |
| `c9_iddcf` | `nvarchar(6)` | não | `''` |  |
| `c9_carga` | `nvarchar(6)` | não | `''` |  |

**Índices:** `pedidos_venda_liberacoes_r_e_c_n_o__unique` único (r_e_c_n_o_) · `pedidos_venda_liberacoes_c9_pedido_c9_filial_index` (c9_pedido, c9_filial) · `pedidos_venda_liberacoes_c5_emissao_index` (c5_emissao)

### pedidos_venda_movimento_dia

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `dia` | `nchar(8)` | não |  |  |
| `indicador` | `nvarchar(20)` | não |  |  |
| `quantidade` | `float(53)` | não | `'0'` |  |
| `valor` | `float(53)` | não | `'0'` |  |
| `pedidos` | `int` | não | `'0'` |  |
| `itens` | `int` | não | `'0'` |  |

**Índices:** `pedidos_venda_movimento_dia_dia_indicador_unique` único (dia, indicador)

### pedidos_venda_notas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `d2_filial` | `nvarchar(8)` | não | `''` |  |
| `d2_pedido` | `nvarchar(10)` | não | `''` |  |
| `d2_itempv` | `nvarchar(4)` | não | `''` |  |
| `d2_doc` | `nvarchar(9)` | não | `''` |  |
| `d2_serie` | `nvarchar(3)` | não | `''` |  |
| `d2_cod` | `nvarchar(30)` | não | `''` |  |
| `d2_emissao` | `nchar(8)` | não | `''` |  |
| `d2_quant` | `float(53)` | não | `'0'` |  |
| `d2_prcven` | `float(53)` | não | `'0'` |  |
| `d2_total` | `float(53)` | não | `'0'` |  |
| `c5_emissao` | `nchar(8)` | não | `''` |  |
| `r_e_c_n_o_` | `int` | não |  |  |
| `sincronizado_em` | `datetime` | sim |  |  |

**Índices:** `pedidos_venda_notas_r_e_c_n_o__unique` único (r_e_c_n_o_) · `pedidos_venda_notas_d2_pedido_d2_filial_index` (d2_pedido, d2_filial) · `pedidos_venda_notas_d2_emissao_index` (d2_emissao)

### pedidos_venda_partes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `c5_filial` | `nvarchar(8)` | não | `''` |  |
| `c5_num` | `nvarchar(10)` | não | `''` |  |
| `c6_item` | `nvarchar(4)` | não | `''` |  |
| `etapa` | `nvarchar(30)` | não |  |  |
| `quantidade` | `float(53)` | não | `'0'` |  |
| `valor` | `float(53)` | não | `'0'` |  |
| `desde` | `datetime` | sim |  |  |
| `dia_referencia` | `nchar(8)` | não | `''` |  |

**Índices:** `pedidos_venda_partes_etapa_c5_num_index` (etapa, c5_num) · `pedidos_venda_partes_c5_num_c5_filial_index` (c5_num, c5_filial)

### pedidos_venda_produtividade

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `dia` | `nchar(8)` | não |  |  |
| `atividade` | `nvarchar(20)` | não |  |  |
| `funcionario` | `nvarchar(6)` | não | `''` |  |
| `funcionario_nome` | `nvarchar(30)` | não | `''` |  |
| `quantidade` | `float(53)` | não | `'0'` |  |
| `valor` | `float(53)` | não | `'0'` |  |
| `movimentos` | `int` | não | `'0'` |  |
| `pedidos` | `int` | não | `'0'` |  |
| `itens` | `int` | não | `'0'` |  |
| `minutos` | `int` | não | `'0'` |  |

**Índices:** `pedidos_venda_produtividade_dia_atividade_index` (dia, atividade) · `pedidos_venda_produtividade_funcionario_index` (funcionario)

### pedidos_venda_tempos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `c5_filial` | `nvarchar(8)` | não | `''` |  |
| `c5_num` | `nvarchar(10)` | não | `''` |  |
| `c6_item` | `nvarchar(4)` | não | `''` |  |
| `etapa` | `nvarchar(30)` | não |  |  |
| `inicio` | `datetime` | sim |  |  |
| `fim` | `datetime` | sim |  |  |
| `minutos` | `int` | sim |  |  |
| `origem` | `nvarchar(20)` | não | `''` |  |

**Índices:** `pedidos_venda_tempos_c5_num_c5_filial_c6_item_index` (c5_num, c5_filial, c6_item)

### pedidos_venda_volumes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `dcu_filial` | `nvarchar(8)` | não | `''` |  |
| `dcu_pedido` | `nvarchar(10)` | não | `''` |  |
| `dcu_carga` | `nvarchar(6)` | não | `''` |  |
| `dcu_codmnt` | `nvarchar(6)` | não | `''` |  |
| `dcu_codvol` | `nvarchar(10)` | não | `''` |  |
| `dcu_datini` | `nchar(8)` | não | `''` |  |
| `dcu_horini` | `nvarchar(8)` | não | `''` |  |
| `dcu_datfim` | `nchar(8)` | não | `''` |  |
| `dcu_horfim` | `nvarchar(8)` | não | `''` |  |
| `dcu_operad` | `nvarchar(6)` | não | `''` |  |
| `dcu_nomope` | `nvarchar(30)` | não | `''` |  |
| `dcu_stconf` | `nchar(1)` | não | `''` |  |
| `dcu_origem` | `nchar(1)` | não | `''` |  |
| `dcu_docto` | `nvarchar(9)` | não | `''` |  |
| `c5_emissao` | `nchar(8)` | não | `''` |  |
| `r_e_c_n_o_` | `int` | não |  |  |
| `sincronizado_em` | `datetime` | sim |  |  |

**Índices:** `pedidos_venda_volumes_r_e_c_n_o__unique` único (r_e_c_n_o_) · `pedidos_venda_volumes_dcu_pedido_dcu_filial_index` (dcu_pedido, dcu_filial) · `pedidos_venda_volumes_dcu_datini_index` (dcu_datini)

### pedidos_venda_wms

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `d12_filial` | `nvarchar(8)` | não | `''` |  |
| `d12_doc` | `nvarchar(10)` | não | `''` |  |
| `d12_serie` | `nvarchar(4)` | não | `''` |  |
| `d12_produt` | `nvarchar(30)` | não | `''` |  |
| `d12_iddcf` | `nvarchar(6)` | não | `''` |  |
| `d12_idmov` | `nvarchar(10)` | não | `''` |  |
| `d12_status` | `nchar(1)` | não | `''` |  |
| `d12_servic` | `nvarchar(3)` | não | `''` |  |
| `d12_tarefa` | `nvarchar(3)` | não | `''` |  |
| `d12_ativid` | `nvarchar(3)` | não | `''` |  |
| `d12_ordati` | `nvarchar(2)` | não | `''` |  |
| `d12_qtdori` | `float(53)` | não | `'0'` |  |
| `d12_qtdmov` | `float(53)` | não | `'0'` |  |
| `d12_dtgera` | `nchar(8)` | não | `''` |  |
| `d12_hrgera` | `nvarchar(8)` | não | `''` |  |
| `d12_datini` | `nchar(8)` | não | `''` |  |
| `d12_horini` | `nvarchar(8)` | não | `''` |  |
| `d12_datfim` | `nchar(8)` | não | `''` |  |
| `d12_horfim` | `nvarchar(8)` | não | `''` |  |
| `d12_rechum` | `nvarchar(6)` | não | `''` |  |
| `recurso_nome` | `nvarchar(30)` | não | `''` |  |
| `d12_endori` | `nvarchar(15)` | não | `''` |  |
| `d12_enddes` | `nvarchar(15)` | não | `''` |  |
| `d12_carga` | `nvarchar(6)` | não | `''` |  |
| `c5_emissao` | `nchar(8)` | não | `''` |  |
| `r_e_c_n_o_` | `int` | não |  |  |
| `sincronizado_em` | `datetime` | sim |  |  |

**Índices:** `pedidos_venda_wms_r_e_c_n_o__unique` único (r_e_c_n_o_) · `pedidos_venda_wms_d12_doc_d12_filial_index` (d12_doc, d12_filial) · `pedidos_venda_wms_d12_iddcf_index` (d12_iddcf) · `pedidos_venda_wms_d12_datfim_index` (d12_datfim)

### perdas_op

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `ordem_producao_id` | `bigint` | não |  | FK → `ordens_producao.id` |
| `maquina_id` | `bigint` | sim |  | FK → `maquinas.id` |
| `dia` | `date` | não |  |  |
| `quantidade` | `decimal(18,` | sim |  |  |
| `peso` | `decimal(18,` | sim |  |  |
| `peso_unitario` | `decimal(18,` | sim |  |  |
| `origem` | `nvarchar(12)` | não | `'portal'` |  |
| `observacao` | `nvarchar(500)` | sim |  |  |
| `excluido_em` | `datetime` | sim |  |  |
| `excluido_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `turno` | `tinyint` | sim |  |  |
| `defeito` | `nvarchar(30)` | sim |  |  |

**Índices:** `perdas_op_ordem_producao_id_excluido_em_index` (ordem_producao_id, excluido_em)

### plantas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `codigo` | `nvarchar(20)` | não |  |  |
| `nome` | `nvarchar(120)` | não |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `unidade` | `nvarchar(20)` | não | `'manutencao'` |  |

**Índices:** `plantas_codigo_unique` único (codigo) · `plantas_unidade_index` (unidade)

**Regras (CHECK, só no SQL Server):** `ck_plantas_unidade`: `unidade IN ('manutencao', 'tecnologia', 'ferramentaria', 'ambos')`

### portaria_de_para_usuarios

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `cd_func` | `int` | não |  |  |
| `usuario_id` | `bigint` | não |  | FK → `usuarios.id` |
| `origem` | `nvarchar(20)` | não | `'manual'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `portaria_de_para_usuarios_cd_func_unique` único (cd_func)

### portaria_eventos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `tabela` | `nvarchar(10)` | não |  |  |
| `registro_id` | `int` | não |  |  |
| `acao` | `nvarchar(30)` | não |  |  |
| `detalhe` | `nvarchar(255)` | sim |  |  |
| `usuario_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `ip` | `nvarchar(45)` | sim |  |  |
| `em` | `datetime` | não |  |  |

**Índices:** `portaria_eventos_tabela_registro_id_index` (tabela, registro_id) · `portaria_eventos_em_index` (em)

### portaria_fornecedores

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `cnpj` | `nvarchar(14)` | não |  |  |
| `nome` | `nvarchar(50)` | não |  |  |
| `origem` | `nvarchar(20)` | não | `'portal'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `nome_confirmado_em` | `datetime` | sim |  |  |
| `nome_confirmado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `portaria_fornecedores_cnpj_unique` único (cnpj)

### portaria_frota_desativados

**Origem:** Sistema OEE · **Chave primária:** `veiculo_id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `veiculo_id` | `int` | não |  | PK |
| `desativado_em` | `datetime` | não |  |  |
| `desativado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

### portaria_gestor_veiculos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `usuario_id` | `bigint` | não |  | FK → `usuarios.id` |
| `veiculo` | `nvarchar(50)` | não |  |  |
| `placa` | `nvarchar(50)` | não |  |  |
| `placa_normalizada` | `nvarchar(50)` | não |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `origem` | `nvarchar(20)` | não | `'portal'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `portaria_gestor_veiculos_usuario_id_placa_normalizada_unique` único (usuario_id, placa_normalizada)

### portaria_importacoes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `situacao` | `nvarchar(20)` | não | `'executando'` |  |
| `tabela_atual` | `nvarchar(10)` | sim |  |  |
| `progresso` | `nvarchar(max)` | sim |  |  |
| `mensagem` | `nvarchar(max)` | sim |  |  |
| `usuario_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `iniciado_em` | `datetime` | não |  |  |
| `sinal_em` | `datetime` | sim |  |  |
| `concluido_em` | `datetime` | sim |  |  |

**Índices:** `portaria_importacoes_situacao_iniciado_em_index` (situacao, iniciado_em)

### portaria_motorista_veiculos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `motorista_id` | `bigint` | não |  | FK → `portaria_motoristas.id` |
| `veiculo` | `nvarchar(50)` | não |  |  |
| `placa` | `nvarchar(50)` | não |  |  |
| `placa_normalizada` | `nvarchar(50)` | não |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `portaria_motorista_veiculos_motorista_id_placa_normalizada_unique` único (motorista_id, placa_normalizada) · `portaria_motorista_veiculos_placa_normalizada_index` (placa_normalizada)

### portaria_motoristas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `rg` | `nvarchar(50)` | não |  |  |
| `rg_normalizado` | `nvarchar(50)` | não |  |  |
| `nome` | `nvarchar(50)` | não |  |  |
| `telefone` | `nvarchar(50)` | sim |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `origem` | `nvarchar(20)` | não | `'portal'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `portaria_motoristas_rg_normalizado_unique` único (rg_normalizado) · `portaria_motoristas_nome_index` (nome)

### portaria_nota_visitas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `nota_id` | `int` | não |  |  |
| `visita_id` | `int` | não |  |  |
| `criado_em` | `datetime` | sim |  |  |

**Índices:** `portaria_nota_visitas_nota_id_unique` único (nota_id) · `portaria_nota_visitas_visita_id_index` (visita_id)

### portaria_notas_em_maos

**Origem:** Sistema OEE · **Chave primária:** `nota_id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `nota_id` | `int` | não |  | PK |
| `criado_em` | `datetime` | não |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

### produtos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `codigo` | `nvarchar(40)` | não |  |  |
| `descricao` | `nvarchar(200)` | não |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `produtos_codigo_unique` único (codigo)

### produtos_protheus

**Origem:** Protheus — sincronizada de `Compras.SB1` · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `b1_filial` | `nvarchar(8)` | não | `''` |  |
| `b1_cod` | `nvarchar(30)` | não |  |  |
| `b1_desc` | `nvarchar(120)` | não | `''` |  |
| `b1_tipo` | `nvarchar(2)` | não | `''` |  |
| `b1_um` | `nvarchar(2)` | não | `''` |  |
| `b1_grupo` | `nvarchar(10)` | não | `''` |  |
| `b1_msblql` | `nchar(1)` | não | `'2'` |  |
| `d_e_l_e_t_` | `nchar(1)` | não | `' '` |  |
| `r_e_c_n_o_` | `int` | sim |  |  |
| `sincronizado_em` | `datetime` | sim |  |  |
| `b1_qb` | `float(53)` | sim |  |  |
| `b1_peso` | `float(53)` | sim |  |  |
| `b1_import` | `nchar(1)` | sim |  |  |
| `b1_origem` | `nchar(1)` | sim |  |  |
| `b1_tipobn` | `nvarchar(10)` | sim |  |  |

**Índices:** `produtos_protheus_b1_filial_b1_cod_unique` único (b1_filial, b1_cod) · `produtos_protheus_b1_cod_index` (b1_cod)

**Regras (CHECK, só no SQL Server):** `ck_produtos_protheus_msblql`: `b1_msblql IN ('1', '2')`

### registros_login

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `usuario_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `email` | `nvarchar(320)` | sim |  |  |
| `data_hora` | `datetime` | não |  |  |
| `sucesso` | `bit` | não |  |  |
| `motivo` | `nvarchar(200)` | sim |  |  |
| `ip` | `nvarchar(45)` | sim |  |  |
| `navegador` | `nvarchar(400)` | sim |  |  |
| `evento` | `nvarchar(30)` | sim |  |  |

**Índices:** `registros_login_data_hora_index` (data_hora) · `registros_login_usuario_id_data_hora_index` (usuario_id, data_hora)

### regras_etapa_pedido

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `etapa` | `nvarchar(30)` | não |  |  |
| `campo` | `nvarchar(10)` | não |  |  |
| `operador` | `nvarchar(12)` | não | `'igual'` |  |
| `valores` | `nvarchar(200)` | não | `''` |  |
| `observacao` | `nvarchar(200)` | sim |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `regras_etapa_pedido_etapa_ativo_index` (etapa, ativo)

### rh_aniversariantes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `lista_id` | `bigint` | não |  | FK → `rh_aniversariantes_listas.id` |
| `dia` | `tinyint` | não |  |  |
| `nome` | `nvarchar(150)` | não |  |  |
| `setor` | `nvarchar(100)` | sim |  |  |
| `registro` | `nvarchar(30)` | sim |  |  |
| `usuario_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `vinculo` | `nvarchar(10)` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `rh_aniversariantes_lista_id_dia_index` (lista_id, dia)

### rh_aniversariantes_listas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `ano` | `smallint` | não |  |  |
| `mes` | `tinyint` | não |  |  |
| `arquivo_nome` | `nvarchar(200)` | sim |  |  |
| `total` | `int` | não | `'0'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `rh_aniversariantes_listas_ano_mes_index` (ano, mes)

### rh_aniversarios_postagens

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `dia` | `nvarchar(10)` | não |  |  |
| `id_post` | `bigint` | sim |  |  |
| `total` | `int` | não | `'0'` |  |
| `criado_em` | `datetime` | sim |  |  |

**Índices:** `rh_aniversarios_postagens_dia_unique` único (dia) · `rh_aniversarios_postagens_id_post_index` (id_post)

### roteiros_operacao

**Origem:** Protheus — sincronizada de `Compras.SG2` · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `g2_filial` | `nvarchar(8)` | não | `''` |  |
| `g2_produto` | `nvarchar(30)` | não |  | código → `produtos_protheus.b1_cod` (sem FK) |
| `g2_codigo` | `nvarchar(4)` | não | `''` |  |
| `g2_operac` | `nvarchar(4)` | não | `''` |  |
| `g2_descri` | `nvarchar(120)` | não | `''` |  |
| `g2_recurso` | `nvarchar(10)` | não | `''` |  |
| `g2_ctrab` | `nvarchar(10)` | não | `''` | código → `maquinas.codigo` (sem FK) |
| `g2_ferram` | `nvarchar(10)` | não | `''` | código → `ferramentas.h4_codigo` (sem FK) |
| `g2_tpoper` | `nchar(1)` | não | `''` |  |
| `g2_setup` | `float(53)` | não | `'0'` |  |
| `g2_tempad` | `float(53)` | não | `'0'` |  |
| `g2_lotepad` | `float(53)` | não | `'0'` |  |
| `g2_maoobra` | `float(53)` | não | `'0'` |  |
| `d_e_l_e_t_` | `nchar(1)` | não | `' '` |  |
| `r_e_c_n_o_` | `int` | sim |  |  |
| `sincronizado_em` | `datetime` | sim |  |  |

**Índices:** `roteiros_operacao_g2_filial_g2_produto_g2_codigo_g2_operac_unique` único (g2_filial, g2_produto, g2_codigo, g2_operac) · `roteiros_operacao_g2_produto_index` (g2_produto) · `roteiros_operacao_g2_ferram_index` (g2_ferram) · `roteiros_operacao_g2_ctrab_index` (g2_ctrab)

### sessions

**Origem:** Infraestrutura do Laravel · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `nvarchar(255)` | não |  | PK |
| `user_id` | `bigint` | sim |  |  |
| `ip_address` | `nvarchar(45)` | sim |  |  |
| `user_agent` | `nvarchar(max)` | sim |  |  |
| `payload` | `nvarchar(max)` | não |  |  |
| `last_activity` | `int` | não |  |  |

**Índices:** `sessions_user_id_index` (user_id) · `sessions_last_activity_index` (last_activity)

### sincronizacoes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `chave` | `nvarchar(40)` | não |  |  |
| `origem` | `nvarchar(160)` | não |  |  |
| `disparo` | `nvarchar(20)` | não |  |  |
| `usuario_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `iniciado_em` | `datetime` | não |  |  |
| `terminado_em` | `datetime` | sim |  |  |
| `situacao` | `nvarchar(20)` | não |  |  |
| `lidos` | `int` | não | `'0'` |  |
| `novos` | `int` | não | `'0'` |  |
| `atualizados` | `int` | não | `'0'` |  |
| `ignorados` | `int` | não | `'0'` |  |
| `mensagem` | `nvarchar(1000)` | sim |  |  |
| `excluidos` | `int` | não | `'0'` |  |
| `sinal_em` | `datetime` | sim |  |  |
| `ultimo_recno` | `bigint` | sim |  |  |

**Índices:** `sincronizacoes_chave_iniciado_em_index` (chave, iniciado_em)

**Regras (CHECK, só no SQL Server):** `ck_sincronizacoes_situacao`: `situacao IN ('executando', 'sucesso', 'erro')` · `ck_sincronizacoes_disparo`: `disparo IN ('manual', 'agendado', 'comando')`

### sincronizacoes_completas

**Origem:** Sistema OEE · **Chave primária:** `chave`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `chave` | `nvarchar(60)` | não |  | PK |
| `ultima_completa_em` | `datetime` | não |  |  |

### site_assuntos_contato

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `nome` | `nvarchar(100)` | não |  |  |
| `descricao` | `nvarchar(255)` | sim |  |  |
| `ordem` | `int` | não | `'0'` |  |
| `ativo` | `bit` | não | `'1'` |  |
| `excluido_em` | `datetime` | sim |  |  |
| `excluido_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `site_assuntos_contato_excluido_em_ativo_ordem_index` (excluido_em, ativo, ordem)

### site_contatos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `perfil` | `nvarchar(30)` | não |  |  |
| `nome` | `nvarchar(120)` | não |  |  |
| `email` | `nvarchar(150)` | não |  |  |
| `telefone` | `nvarchar(30)` | sim |  |  |
| `cidade` | `nvarchar(120)` | não |  |  |
| `assunto` | `nvarchar(120)` | sim |  |  |
| `mensagem` | `nvarchar(4000)` | não |  |  |
| `pagina` | `nvarchar(255)` | sim |  |  |
| `ip` | `nvarchar(45)` | sim |  |  |
| `navegador` | `nvarchar(255)` | sim |  |  |
| `criado_em` | `datetime` | não |  |  |
| `assunto_id` | `bigint` | sim |  | FK → `site_assuntos_contato.id` |
| `situacao` | `nvarchar(20)` | não | `'novo'` |  |
| `responsavel_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `lido_em` | `datetime` | sim |  |  |
| `aviso_enviado_em` | `datetime` | sim |  |  |
| `aviso_tentativas` | `int` | não | `'0'` |  |
| `aviso_erro` | `nvarchar(500)` | sim |  |  |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `site_contatos_perfil_index` (perfil) · `site_contatos_email_index` (email) · `site_contatos_criado_em_index` (criado_em) · `site_contatos_situacao_criado_em_index` (situacao, criado_em) · `site_contatos_assunto_id_index` (assunto_id) · `site_contatos_aviso_enviado_em_aviso_tentativas_index` (aviso_enviado_em, aviso_tentativas)

### site_curriculos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `oportunidade_id` | `bigint` | sim |  | FK → `site_oportunidades.id` |
| `oportunidade_titulo` | `nvarchar(120)` | sim |  |  |
| `nome` | `nvarchar(120)` | não |  |  |
| `email` | `nvarchar(150)` | não |  |  |
| `telefone` | `nvarchar(30)` | não |  |  |
| `cidade` | `nvarchar(100)` | não |  |  |
| `area_interesse` | `nvarchar(80)` | sim |  |  |
| `linkedin` | `nvarchar(255)` | sim |  |  |
| `mensagem` | `nvarchar(max)` | sim |  |  |
| `arquivo` | `nvarchar(255)` | não |  |  |
| `arquivo_nome` | `nvarchar(150)` | não |  |  |
| `arquivo_tipo` | `nvarchar(100)` | não |  |  |
| `arquivo_bytes` | `int` | não |  |  |
| `situacao` | `nvarchar(20)` | não | `'novo'` |  |
| `responsavel_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `ip` | `nvarchar(45)` | sim |  |  |
| `navegador` | `nvarchar(255)` | sim |  |  |
| `recebido_em` | `datetime` | não |  |  |
| `lido_em` | `datetime` | sim |  |  |
| `aviso_enviado_em` | `datetime` | sim |  |  |
| `aviso_tentativas` | `int` | não | `'0'` |  |
| `aviso_erro` | `nvarchar(500)` | sim |  |  |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `site_curriculos_situacao_recebido_em_index` (situacao, recebido_em) · `site_curriculos_oportunidade_id_recebido_em_index` (oportunidade_id, recebido_em) · `site_curriculos_aviso_enviado_em_aviso_tentativas_index` (aviso_enviado_em, aviso_tentativas)

### site_destinatarios

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `origem` | `nvarchar(20)` | não |  |  |
| `origem_id` | `bigint` | sim |  |  |
| `usuario_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `email` | `nvarchar(150)` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |

**Índices:** `site_destinatarios_origem_origem_id_index` (origem, origem_id)

**Regras (CHECK, só no SQL Server):** `ck_site_destinatarios_origem`: `origem IN ('assunto', 'oportunidade', 'curriculos')`

### site_eventos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `registro` | `nvarchar(20)` | não |  |  |
| `registro_id` | `bigint` | não |  |  |
| `tipo` | `nvarchar(20)` | não |  |  |
| `texto` | `nvarchar(max)` | sim |  |  |
| `usuario_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `criado_em` | `datetime` | não |  |  |

**Índices:** `site_eventos_registro_registro_id_id_index` (registro, registro_id, id)

### site_oportunidades

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `titulo` | `nvarchar(120)` | não |  |  |
| `area` | `nvarchar(80)` | sim |  |  |
| `local` | `nvarchar(100)` | não |  |  |
| `tipo_contratacao` | `nvarchar(30)` | não |  |  |
| `modalidade` | `nvarchar(20)` | não |  |  |
| `descricao` | `nvarchar(max)` | não |  |  |
| `requisitos` | `nvarchar(max)` | sim |  |  |
| `beneficios` | `nvarchar(max)` | sim |  |  |
| `situacao` | `nvarchar(20)` | não | `'rascunho'` |  |
| `publicar_ate` | `date` | sim |  |  |
| `publicada_em` | `datetime` | sim |  |  |
| `excluido_em` | `datetime` | sim |  |  |
| `excluido_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `site_oportunidades_excluido_em_situacao_index` (excluido_em, situacao)

### smtp_configuracao

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `host` | `nvarchar(150)` | não |  |  |
| `porta` | `int` | não | `'587'` |  |
| `criptografia` | `nvarchar(10)` | não | `'tls'` |  |
| `usuario` | `nvarchar(150)` | sim |  |  |
| `senha` | `nvarchar(max)` | sim |  |  |
| `remetente_email` | `nvarchar(150)` | não |  |  |
| `remetente_nome` | `nvarchar(100)` | não |  |  |
| `tempo_limite` | `int` | não | `'15'` |  |
| `verificar_certificado` | `bit` | não | `'1'` |  |
| `ativo` | `bit` | não | `'1'` |  |
| `ultimo_teste_em` | `datetime` | sim |  |  |
| `ultimo_teste_ok` | `bit` | sim |  |  |
| `ultimo_teste_erro` | `nvarchar(500)` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

### solicitacoes_material

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `unidade` | `nvarchar(20)` | não |  |  |
| `solicitante_id` | `bigint` | não |  | FK → `usuarios.id` |
| `status` | `nvarchar(12)` | não | `'pendente'` |  |
| `observacao` | `nvarchar(1000)` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `solicitacoes_material_unidade_status_id_index` (unidade, status, id) · `solicitacoes_material_solicitante_id_id_index` (solicitante_id, id)

**Regras (CHECK, só no SQL Server):** `ck_solicitacoes_material_unidade`: `unidade IN ('manutencao', 'tecnologia', 'ferramentaria')` · `ck_solicitacoes_material_status`: `status IN ('pendente', 'em_analise', 'analisada', 'cancelada')`

### solicitacoes_material_itens

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `solicitacao_material_id` | `bigint` | não |  | FK → `solicitacoes_material.id` |
| `produto_codigo` | `nvarchar(30)` | não |  |  |
| `produto_descricao` | `nvarchar(120)` | não | `''` |  |
| `um` | `nvarchar(4)` | não | `''` |  |
| `centro_custo` | `nvarchar(20)` | não |  |  |
| `quantidade_solicitada` | `decimal(14,` | sim |  |  |
| `prioridade` | `nvarchar(10)` | não | `'media'` |  |
| `observacao` | `nvarchar(1000)` | sim |  |  |
| `status` | `nvarchar(12)` | não | `'pendente'` |  |
| `quantidade_aprovada` | `decimal(14,` | sim |  |  |
| `motivo_reprovacao` | `nvarchar(500)` | sim |  |  |
| `aprovado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `aprovado_em` | `datetime` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `solicitacoes_material_itens_solicitacao_material_id_id_index` (solicitacao_material_id, id) · `solicitacoes_material_itens_status_prioridade_index` (status, prioridade) · `solicitacoes_material_itens_produto_codigo_index` (produto_codigo)

**Regras (CHECK, só no SQL Server):** `ck_solicitacoes_material_itens_prioridade`: `prioridade IN ('alta', 'media', 'baixa')` · `ck_solicitacoes_material_itens_status`: `status IN ('pendente', 'aprovado', 'reprovado')` · `ck_solicitacoes_material_itens_quantidades`: `quantidade_solicitada > 0 AND (quantidade_aprovada IS NULL OR quantidade_aprovada >= 0)`

### solicitacoes_servico

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `unidade` | `nvarchar(20)` | não |  |  |
| `solicitante_id` | `bigint` | não |  | FK → `usuarios.id` |
| `tipo` | `nvarchar(15)` | não |  |  |
| `maquina_id` | `bigint` | sim |  | FK → `maquinas.id` |
| `area_executante_id` | `bigint` | não |  | FK → `os_areas_executantes.id` |
| `centro_custo` | `nvarchar(20)` | sim |  | código → `centros_custo.ctt_custo` (sem FK) |
| `centro_custo_solicitante` | `nvarchar(120)` | sim |  |  |
| `prioridade` | `nvarchar(10)` | não | `'media'` |  |
| `maquina_parada` | `bit` | não | `'0'` |  |
| `descricao` | `nvarchar(2000)` | não |  |  |
| `status` | `nvarchar(12)` | não | `'pendente'` |  |
| `analisado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `analisado_em` | `datetime` | sim |  |  |
| `motivo_rejeicao` | `nvarchar(500)` | sim |  |  |
| `apontamento_estado_id` | `bigint` | sim |  | FK → `apontamentos_estado.id` |
| `ordem_producao_id` | `bigint` | sim |  | FK → `ordens_producao.id` |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `titulo` | `nvarchar(120)` | sim |  |  |
| `risco_integridade` | `bit` | não | `'0'` |  |
| `automatica` | `bit` | não | `'0'` |  |
| `origem_iot` | `nvarchar(120)` | sim |  |  |
| `ferramenta_id` | `bigint` | sim |  | FK → `ferramentas.id` |
| `item_ti_id` | `bigint` | sim |  | FK → `ti_itens.id` |
| `ativo_manutencao_id` | `bigint` | sim |  | FK → `os_ativos.id` |
| `componente_id` | `bigint` | sim |  | FK → `os_componentes.id` |
| `local_id` | `bigint` | sim |  | FK → `os_locais.id` |
| `ferramenta_molde_id` | `bigint` | sim |  | FK → `ferr_ferramentas.id` |
| `prazo_entrega` | `date` | sim |  |  |
| `aprovacao_nivel` | `tinyint` | sim |  |  |
| `aprovado_projetos_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `aprovado_projetos_em` | `datetime` | sim |  |  |

**Índices:** `solicitacoes_servico_unidade_status_id_index` (unidade, status, id) · `solicitacoes_servico_solicitante_id_id_index` (solicitante_id, id) · `solicitacoes_servico_maquina_id_index` (maquina_id) · `solicitacoes_servico_ferramenta_id_index` (ferramenta_id) · `solicitacoes_servico_item_ti_id_index` (item_ti_id) · `solicitacoes_servico_ativo_manutencao_id_index` (ativo_manutencao_id) · `solicitacoes_servico_componente_id_index` (componente_id) · `solicitacoes_servico_local_id_index` (local_id)

**Regras (CHECK, só no SQL Server):** `ck_solicitacoes_servico_unidade`: `unidade IN ('manutencao', 'tecnologia', 'ferramentaria')` · `ck_solicitacoes_servico_tipo`: `tipo IN ('corretiva', 'preventiva', 'servico_geral', 'troca_formacao', 'andamento')` · `ck_solicitacoes_servico_prioridade`: `prioridade IN ('baixa', 'media', 'alta', 'urgente')` · `ck_solicitacoes_servico_status`: `status IN ('pendente', 'aprovada', 'rejeitada', 'cancelada')`

### ss_anexos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `solicitacao_id` | `bigint` | não |  | FK → `solicitacoes_servico.id` |
| `usuario_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `nome` | `nvarchar(200)` | não |  |  |
| `caminho` | `nvarchar(300)` | não |  |  |
| `mime` | `nvarchar(120)` | sim |  |  |
| `tamanho` | `bigint` | não | `'0'` |  |
| `criado_em` | `datetime` | sim |  |  |

**Índices:** `ss_anexos_solicitacao_id_index` (solicitacao_id)

### sugestoes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `usuario_id` | `bigint` | não |  | FK → `usuarios.id` |
| `tipo` | `nvarchar(20)` | não |  |  |
| `modulo` | `nvarchar(60)` | sim |  |  |
| `titulo` | `nvarchar(150)` | não |  |  |
| `descricao` | `nvarchar(max)` | não |  |  |
| `arquivo` | `nvarchar(300)` | sim |  |  |
| `arquivo_tipo` | `nvarchar(50)` | sim |  |  |
| `pagina` | `nvarchar(300)` | sim |  |  |
| `situacao` | `nvarchar(20)` | não | `'nova'` |  |
| `resposta` | `nvarchar(max)` | sim |  |  |
| `respondido_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `respondido_em` | `datetime` | sim |  |  |
| `autor_leu_em` | `datetime` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `sugestoes_situacao_index` (situacao) · `sugestoes_usuario_id_respondido_em_index` (usuario_id, respondido_em)

### teams_bot_conversas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `usuario_id` | `bigint` | não |  | FK → `usuarios.id` |
| `conversa_id` | `nvarchar(400)` | não |  |  |
| `service_url` | `nvarchar(300)` | não |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `atualizado_em` | `datetime` | sim |  |  |

**Índices:** `teams_bot_conversas_usuario_id_unique` único (usuario_id)

### teams_conta

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `conta_oid` | `nvarchar(36)` | sim |  |  |
| `conta_email` | `nvarchar(320)` | sim |  |  |
| `conta_nome` | `nvarchar(200)` | sim |  |  |
| `refresh_token` | `nvarchar(max)` | sim |  |  |
| `access_token` | `nvarchar(max)` | sim |  |  |
| `token_expira_em` | `datetime` | sim |  |  |
| `escopos` | `nvarchar(1000)` | sim |  |  |
| `conectado_em` | `datetime` | sim |  |  |
| `conectado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `ultimo_uso_em` | `datetime` | sim |  |  |
| `ultimo_erro` | `nvarchar(1000)` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `atualizado_em` | `datetime` | sim |  |  |

### teams_faltas_estado

**Origem:** Sistema OEE · **Chave primária:** `falta_id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `falta_id` | `bigint` | não |  | PK |
| `zb5_status` | `nchar(1)` | não | `'P'` |  |
| `zb5_qtdsol` | `float(53)` | não | `'0'` |  |
| `zb5_qtdate` | `float(53)` | não | `'0'` |  |
| `zb5_produt` | `nvarchar(16)` | não | `''` |  |
| `zb5_pedido` | `nvarchar(6)` | não | `''` |  |
| `excluida` | `bit` | não | `'0'` |  |
| `visto_em` | `datetime` | sim |  |  |

### teams_gatilho_avisos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `gatilho_id` | `bigint` | não |  | FK → `teams_gatilhos.id` |
| `chave` | `nvarchar(200)` | não |  |  |
| `registro_id` | `bigint` | sim |  |  |
| `texto` | `nvarchar(max)` | não |  |  |
| `situacao` | `nvarchar(20)` | não |  |  |
| `tentativas` | `smallint` | não | `'0'` |  |
| `enviados` | `nvarchar(2000)` | sim |  |  |
| `erro` | `nvarchar(1000)` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `enviado_em` | `datetime` | sim |  |  |
| `usuario_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `teams_gatilho_avisos_gatilho_id_chave_unique` único (gatilho_id, chave) · `teams_gatilho_avisos_situacao_index` (situacao)

### teams_gatilho_destinos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `gatilho_id` | `bigint` | não |  | FK → `teams_gatilhos.id` |
| `tipo` | `nvarchar(20)` | não |  |  |
| `usuario_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `grupo_ref` | `nvarchar(400)` | sim |  |  |
| `grupo_nome` | `nvarchar(300)` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |

### teams_gatilhos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `chave` | `nvarchar(60)` | não |  |  |
| `ativo` | `bit` | não | `'0'` |  |
| `ativado_em` | `datetime` | sim |  |  |
| `ultimo_id` | `bigint` | sim |  |  |
| `verificado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `criado_em` | `datetime` | sim |  |  |
| `atualizado_em` | `datetime` | sim |  |  |

**Índices:** `teams_gatilhos_chave_unique` único (chave)

### teams_mensagens

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `destino_tipo` | `nvarchar(20)` | não |  |  |
| `usuario_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `destino_ref` | `nvarchar(400)` | sim |  |  |
| `destino_nome` | `nvarchar(300)` | sim |  |  |
| `texto` | `nvarchar(max)` | não |  |  |
| `status` | `nvarchar(20)` | não |  |  |
| `erro` | `nvarchar(1000)` | sim |  |  |
| `chat_id` | `nvarchar(200)` | sim |  |  |
| `mensagem_id` | `nvarchar(100)` | sim |  |  |
| `remetente_email` | `nvarchar(320)` | sim |  |  |
| `enviado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `criado_em` | `datetime` | sim |  |  |
| `gatilho_id` | `bigint` | sim |  | FK → `teams_gatilhos.id` |

**Índices:** `teams_mensagens_criado_em_index` (criado_em)

### ti_descricoes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `unidade` | `nvarchar(20)` | não | `'tecnologia'` |  |
| `tipo_id` | `bigint` | sim |  | FK → `ti_tipos.id` |
| `descricao` | `nvarchar(150)` | não |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `ti_descricoes_ativo_tipo_id_index` (ativo, tipo_id)

### ti_item_atributos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `item_id` | `bigint` | não |  | FK → `ti_itens.id` |
| `nome` | `nvarchar(60)` | não |  |  |
| `valor` | `nvarchar(255)` | sim |  |  |
| `ordem` | `int` | não | `'0'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `atualizado_em` | `datetime` | sim |  |  |

**Índices:** `ti_item_atributos_item_id_ordem_index` (item_id, ordem) · `ti_item_atributos_nome_index` (nome)

### ti_itens

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `unidade` | `nvarchar(20)` | não | `'tecnologia'` |  |
| `categoria` | `nvarchar(20)` | não |  |  |
| `tipo_id` | `bigint` | não |  | FK → `ti_tipos.id` |
| `patrimonio` | `nvarchar(30)` | sim |  |  |
| `descricao` | `nvarchar(150)` | não |  |  |
| `marca` | `nvarchar(60)` | sim |  |  |
| `modelo` | `nvarchar(80)` | sim |  |  |
| `numero_serie` | `nvarchar(80)` | sim |  |  |
| `hostname` | `nvarchar(60)` | sim |  |  |
| `especificacao` | `nvarchar(max)` | sim |  |  |
| `acessorios` | `nvarchar(255)` | sim |  |  |
| `centro_custo` | `nvarchar(20)` | sim |  |  |
| `local` | `nvarchar(100)` | sim |  |  |
| `responsavel_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `responsavel_desde` | `datetime` | sim |  |  |
| `situacao` | `nvarchar(20)` | não | `'estoque'` |  |
| `data_compra` | `date` | sim |  |  |
| `nota_fiscal` | `nvarchar(30)` | sim |  |  |
| `fornecedor` | `nvarchar(100)` | sim |  |  |
| `garantia_ate` | `date` | sim |  |  |
| `valor` | `decimal(14,` | sim |  |  |
| `licenca_chave` | `nvarchar(255)` | sim |  |  |
| `quantidade_licencas` | `int` | sim |  |  |
| `vencimento` | `date` | sim |  |  |
| `linha_numero` | `nvarchar(20)` | sim |  |  |
| `operadora` | `nvarchar(40)` | sim |  |  |
| `plano` | `nvarchar(80)` | sim |  |  |
| `vinculado_item_id` | `bigint` | sim |  | FK → `ti_itens.id` |
| `observacao` | `nvarchar(500)` | sim |  |  |
| `baixado_em` | `datetime` | sim |  |  |
| `motivo_baixa` | `nvarchar(255)` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `descricao_id` | `bigint` | sim |  | FK → `ti_descricoes.id` |

**Índices:** `ti_itens_unidade_situacao_index` (unidade, situacao) · `ti_itens_tipo_id_index` (tipo_id) · `ti_itens_responsavel_id_index` (responsavel_id) · `ti_itens_patrimonio_index` (patrimonio) · `ti_itens_vinculado_item_id_index` (vinculado_item_id) · `ti_itens_descricao_id_index` (descricao_id)

### ti_licenca_atribuicoes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `licenca_id` | `bigint` | não |  | FK → `ti_itens.id` |
| `item_id` | `bigint` | sim |  | FK → `ti_itens.id` |
| `usuario_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atribuida_em` | `datetime` | sim |  |  |
| `atribuida_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `removida_em` | `datetime` | sim |  |  |
| `removida_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `observacao` | `nvarchar(255)` | sim |  |  |

**Índices:** `ti_licenca_atribuicoes_licenca_id_removida_em_index` (licenca_id, removida_em) · `ti_licenca_atribuicoes_item_id_index` (item_id) · `ti_licenca_atribuicoes_usuario_id_index` (usuario_id)

### ti_movimentacoes

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `item_id` | `bigint` | não |  | FK → `ti_itens.id` |
| `campo` | `nvarchar(30)` | não |  |  |
| `valor_anterior` | `nvarchar(255)` | sim |  |  |
| `valor_novo` | `nvarchar(255)` | sim |  |  |
| `observacao` | `nvarchar(500)` | sim |  |  |
| `usuario_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `criado_em` | `datetime` | sim |  |  |

**Índices:** `ti_movimentacoes_item_id_criado_em_index` (item_id, criado_em)

### ti_termo_testemunhas

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `termo_id` | `bigint` | não |  | FK → `ti_termos.id` |
| `ordem` | `tinyint` | não |  |  |
| `usuario_id` | `bigint` | não |  | FK → `usuarios.id` |
| `nome` | `nvarchar(120)` | sim |  |  |
| `rg` | `nvarchar(30)` | sim |  |  |
| `imagem_png` | `nvarchar(max)` | sim |  |  |
| `assinado_em` | `datetime` | sim |  |  |
| `registrado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `presencial` | `bit` | não | `'0'` |  |
| `assinado_ip` | `nvarchar(45)` | sim |  |  |
| `definido_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `criado_em` | `datetime` | sim |  |  |

**Índices:** `ti_termo_testemunhas_termo_id_ordem_unique` único (termo_id, ordem) · `ti_termo_testemunhas_usuario_id_assinado_em_index` (usuario_id, assinado_em)

### ti_termos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `item_id` | `bigint` | não |  | FK → `ti_itens.id` |
| `usuario_id` | `bigint` | não |  | FK → `usuarios.id` |
| `status` | `nvarchar(20)` | não | `'pendente'` |  |
| `conteudo` | `nvarchar(max)` | não |  |  |
| `gerado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `criado_em` | `datetime` | sim |  |  |
| `assinado_em` | `datetime` | sim |  |  |
| `nome_assinante` | `nvarchar(120)` | sim |  |  |
| `imagem_png` | `nvarchar(max)` | sim |  |  |
| `registrado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `presencial` | `bit` | não | `'0'` |  |
| `assinado_ip` | `nvarchar(45)` | sim |  |  |
| `assinado_navegador` | `nvarchar(255)` | sim |  |  |
| `cancelado_em` | `datetime` | sim |  |  |
| `motivo_cancelamento` | `nvarchar(255)` | sim |  |  |

**Índices:** `ti_termos_usuario_id_status_index` (usuario_id, status) · `ti_termos_item_id_status_index` (item_id, status)

### ti_tipos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `unidade` | `nvarchar(20)` | não | `'tecnologia'` |  |
| `categoria` | `nvarchar(20)` | não |  |  |
| `nome` | `nvarchar(60)` | não |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `ti_tipos_categoria_ativo_index` (categoria, ativo)

### tipos_operacao_pedido

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `codigo` | `nvarchar(3)` | não |  |  |
| `descricao` | `nvarchar(80)` | não | `''` |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `tipos_operacao_pedido_codigo_unique` único (codigo)

### titulos_pagar_compra

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `e2_filial` | `nvarchar(8)` | não | `''` |  |
| `e2_prefixo` | `nvarchar(3)` | não | `''` |  |
| `e2_num` | `nvarchar(12)` | não | `''` |  |
| `e2_parcela` | `nvarchar(3)` | não | `''` |  |
| `e2_tipo` | `nvarchar(3)` | não | `''` |  |
| `e2_fornece` | `nvarchar(10)` | não | `''` |  |
| `e2_loja` | `nvarchar(4)` | não | `''` |  |
| `e2_emissao` | `nchar(8)` | não | `''` |  |
| `e2_vencrea` | `nchar(8)` | não | `''` |  |
| `e2_baixa` | `nchar(8)` | não | `''` |  |
| `e2_valor` | `float(53)` | não | `'0'` |  |
| `e2_saldo` | `float(53)` | não | `'0'` |  |
| `e2_hist` | `nvarchar(40)` | não | `''` |  |
| `e2_origem` | `nvarchar(10)` | não | `''` |  |
| `s_t_a_m_p_` | `datetime` | sim |  |  |
| `i_n_s_d_t_` | `datetime` | sim |  |  |
| `r_e_c_n_o_` | `int` | não |  |  |
| `sincronizado_em` | `datetime` | sim |  |  |

**Índices:** `titulos_pagar_compra_r_e_c_n_o__unique` único (r_e_c_n_o_) · `titulos_pagar_compra_e2_num_e2_fornece_e2_loja_index` (e2_num, e2_fornece, e2_loja)

### tokens_aplicativo

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `usuario_id` | `bigint` | não |  | FK → `usuarios.id` |
| `token_hash` | `nchar(64)` | não |  |  |
| `dispositivo` | `nvarchar(120)` | sim |  |  |
| `versao_app` | `nvarchar(20)` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `ultimo_uso_em` | `datetime` | sim |  |  |
| `revogado_em` | `datetime` | sim |  |  |

**Índices:** `tokens_aplicativo_token_hash_unique` único (token_hash) · `tokens_aplicativo_usuario_id_revogado_em_index` (usuario_id, revogado_em)

### turnos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `nome` | `nvarchar(60)` | não |  |  |
| `inicio` | `time` | não |  |  |
| `fim` | `time` | não |  |  |
| `ativo` | `bit` | não | `'1'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `turnos_nome_unique` único (nome)

### uso_apis

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `hora` | `datetime` | não |  |  |
| `api` | `nvarchar(20)` | não |  |  |
| `rota` | `nvarchar(150)` | não |  |  |
| `metodo` | `nvarchar(7)` | não |  |  |
| `faixa` | `smallint` | não |  |  |
| `chamadas` | `int` | não | `'0'` |  |
| `duracao_total_ms` | `bigint` | não | `'0'` |  |
| `duracao_max_ms` | `int` | não | `'0'` |  |

**Índices:** `uso_apis_hora_rota_metodo_faixa_unique` único (hora, rota, metodo, faixa) · `uso_apis_api_hora_index` (api, hora)

### usuario_documentos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `usuario_id` | `bigint` | não |  | FK → `usuarios.id` |
| `nacionalidade` | `nvarchar(40)` | sim |  |  |
| `rg` | `nvarchar(max)` | sim |  |  |
| `cpf` | `nvarchar(max)` | sim |  |  |
| `endereco` | `nvarchar(max)` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `usuario_documentos_usuario_id_unique` único (usuario_id)

### usuario_favoritos

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `usuario_id` | `bigint` | não |  | FK → `usuarios.id` |
| `rota` | `nvarchar(150)` | não |  |  |
| `ordem` | `int` | não | `'0'` |  |
| `criado_em` | `datetime` | não |  |  |

**Índices:** `uq_usuario_favoritos` único (usuario_id, rota)

### usuario_perfis

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `usuario_id` | `bigint` | não |  | FK → `usuarios.id` |
| `perfil` | `nvarchar(30)` | não |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `usuario_perfis_usuario_id_perfil_unique` único (usuario_id, perfil)

**Regras (CHECK, só no SQL Server):** `ck_usuario_perfis_perfil`: `perfil IN ('operador', 'admin_producao', 'admin_tecnologia', 'mantenedor_producao', 'mantenedor_tecnologia', 'solicitante_manutencao', 'solicitante_tecnologia', 'solicitante_ferramentaria', 'mantenedor_ferramentaria', 'admin_ferramentaria', 'portaria', 'faturamento', 'gestao_rh', 'webmaster', 'gestor_projetos', 'gestor_ferramentaria', 'rh_integra', 'rh_cardapio', 'rh_biblioteca', 'rh_aniversariantes', 'wm_contato', 'wm_trabalhe', 'gestor_manutencao', 'diretor_industrial')`

### usuario_permissoes

**Origem:** Sistema OEE · **Chave primária:** `usuario_id, permissao`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `usuario_id` | `bigint` | não |  | PK; FK → `usuarios.id` |
| `permissao` | `nvarchar(60)` | não |  | PK |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

### usuarios

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `entra_oid` | `nvarchar(36)` | não |  |  |
| `entra_tenant_id` | `nvarchar(36)` | sim |  |  |
| `nome` | `nvarchar(200)` | sim |  |  |
| `email` | `nvarchar(320)` | sim |  |  |
| `perfil` | `nvarchar(20)` | não | `'sem_acesso'` |  |
| `ativo` | `bit` | não | `'1'` |  |
| `ultimo_login_em` | `datetime` | sim |  |  |
| `criado_em` | `datetime` | sim |  |  |
| `atualizado_em` | `datetime` | sim |  |  |
| `setor` | `nvarchar(120)` | sim |  |  |
| `cargo` | `nvarchar(120)` | sim |  |  |
| `email_contato` | `nvarchar(320)` | sim |  |  |
| `celular` | `nvarchar(40)` | sim |  |  |
| `matricula` | `nvarchar(60)` | sim |  |  |
| `foto` | `nvarchar(255)` | sim |  |  |
| `foto_atualizada_em` | `datetime` | sim |  |  |
| `perfil_entra_em` | `datetime` | sim |  |  |
| `departamento` | `nvarchar(120)` | sim |  |  |
| `local_escritorio` | `nvarchar(120)` | sim |  |  |
| `gerente_nome` | `nvarchar(200)` | sim |  |  |
| `gerente_email` | `nvarchar(320)` | sim |  |  |
| `usuario_protheus` | `nvarchar(25)` | sim |  |  |
| `id_protheus` | `nvarchar(20)` | sim |  |  |
| `ultimo_acesso_em` | `datetime` | sim |  |  |
| `boas_vindas_em` | `datetime` | sim |  |  |
| `permite_app` | `bit` | não | `'0'` |  |
| `foto_entra_etag` | `nvarchar(200)` | sim |  |  |
| `menu_favoritos_recolhido` | `bit` | não | `'0'` |  |
| `entra_conta_habilitada` | `bit` | sim |  |  |
| `entra_situacao_em` | `datetime` | sim |  |  |
| `bloqueado_no_portal_em` | `datetime` | sim |  |  |
| `centro_custo_manual` | `nvarchar(20)` | sim |  |  |
| `centro_custo_manual_em` | `datetime` | sim |  |  |
| `centro_custo_manual_por_id` | `bigint` | sim |  |  |
| `logoff_automatico` | `nvarchar(5)` | sim |  |  |

**Índices:** `usuarios_entra_oid_unique` único (entra_oid) · `usuarios_email_index` (email) · `usuarios_usuario_protheus_index` (usuario_protheus) · `usuarios_id_protheus_index` (id_protheus)

**Regras (CHECK, só no SQL Server):** `ck_usuarios_perfil`: `perfil IN ('sem_acesso', 'operador', 'admin')`

### usuarios_protheus

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `codigo` | `nvarchar(10)` | não |  |  |
| `login` | `nvarchar(25)` | sim |  |  |
| `nome` | `nvarchar(60)` | sim |  |  |
| `email` | `nvarchar(100)` | sim |  |  |
| `bloqueado` | `bit` | sim |  |  |
| `sincronizado_em` | `datetime` | sim |  |  |

**Índices:** `usuarios_protheus_codigo_unique` único (codigo)

### versoes_aplicativo

**Origem:** Sistema OEE · **Chave primária:** `id`

| Coluna | Tipo (SQL Server) | Nulo | Padrão | Chave |
|---|---|---|---|---|
| `id` | `bigint` | não |  | PK (identity) |
| `codigo` | `int` | não |  |  |
| `nome` | `nvarchar(40)` | não |  |  |
| `arquivo` | `nvarchar(255)` | não |  |  |
| `tamanho` | `bigint` | não |  |  |
| `sha256` | `nvarchar(64)` | não |  |  |
| `obrigatoria` | `bit` | não | `'0'` |  |
| `ativo` | `bit` | não | `'1'` |  |
| `observacao` | `nvarchar(1000)` | sim |  |  |
| `unidade` | `nvarchar(20)` | não | `'ambos'` |  |
| `criado_em` | `datetime` | sim |  |  |
| `criado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `atualizado_em` | `datetime` | sim |  |  |
| `atualizado_por_id` | `bigint` | sim |  | FK → `usuarios.id` |
| `excluido_em` | `datetime` | sim |  |  |
| `excluido_por_id` | `bigint` | sim |  | FK → `usuarios.id` |

**Índices:** `versoes_aplicativo_codigo_unique` único (codigo)
