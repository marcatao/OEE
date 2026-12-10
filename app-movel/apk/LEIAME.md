# APK publicado pelo portal

O APK desta pasta (`oee-alumbra.apk`) é publicado automaticamente pelo portal (comando
`aplicativo:publicar-repositorio`, a cada minuto) como versão **obrigatória** do aplicativo.

- Ele é gerado sozinho: `cd app-movel/android && ./gradlew assembleRelease` copia o APK de release para cá
  (tarefa `copiarApkParaPublicacao` em `android/app/build.gradle.kts`), sempre com o mesmo nome.
- Antes de gerar, suba `codigo` e `nome` em `android/versao.properties` e registre a versão em `VERSOES.md`: o portal
  só publica um build que ainda não foi publicado.
- Não coloque outros arquivos aqui.
