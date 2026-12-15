# Публикуване и издаване на SDK пакетите

Ръководство за собственика на хранилището. Всички стъпки по-долу се изпълняват ръчно от него; агентите не създават
хранилища, токени и акаунти, не пускат тагове и не публикуват пакети.

Имена, използвани навсякъде:

| Какво                       | Стойност                                                    |
| --------------------------- | ----------------------------------------------------------- |
| Монорепо                    | `KrestonBulmar/fakturirane-bg-sdk`                          |
| Огледало за PHP (read-only) | `KrestonBulmar/fakturirane-bg-php`                          |
| Composer пакет              | `krestonbulmar/fakturirane-bg` (Packagist)                  |
| npm пакет                   | `@krestonbulmar/fakturirane-bg` (npmjs.com)                 |
| PyPI пакет                  | `fakturirane-bg` (import `fakturirane_bg`)                  |
| Тагове в монорепото         | `php-vX.Y.Z`, `node-vX.Y.Z`, `python-vX.Y.Z`                |
| Таг в огледалото            | `vX.Y.Z` (тагът на PHP без префикса `php-`)                 |
| Тайна (secret)              | `PHP_MIRROR_TOKEN` в environment `release`                  |
| Workflow файлове            | `release-php.yml`, `release-node.yml`, `release-python.yml` |

Където точното име на бутон или меню в GitHub, Packagist или npm не е проверено, текстът казва „в настройките на
хранилището“ и подобни. Интерфейсите се променят; ако нещо не съвпада, търсете по смисъла на настройката.

---

## 1. Монорепото `KrestonBulmar/fakturirane-bg-sdk`

1. В организацията `KrestonBulmar` създайте **ново празно публично хранилище** `fakturirane-bg-sdk` без README,
   `.gitignore` и лиценз (те вече са в локалното хранилище).
2. Локално:

    ```sh
    cd fakturirane.bg-sdk
    git add -A
    git commit -m "chore(repo): bootstrap the SDK monorepo"
    git remote add origin git@github.com:KrestonBulmar/fakturirane-bg-sdk.git
    git push -u origin main
    ```

3. В **Settings → General**:
    - оставете само методите за сливане, които ползвате (например само squash);
    - включете „Automatically delete head branches“;
    - **не** включвайте auto-merge.
4. В **Settings → Rules → Rulesets** създайте:
    - **branch ruleset** за `main`: забранени force push и изтриване, задължителен pull request и задължителни
      проверки (`PHP package`, `Node package`, `Python package`, `Spec drift` — тези, които се изпълняват за
      промяната);
    - **tag ruleset** с цели `php-v*`, `node-v*` и `python-v*`: ограничени създаване, промяна и изтриване; в bypass списъка —
      само ролята Repository admin (вие). Така никой друг не може да пусне издание с таг.
5. В **Settings → Environments** създайте environment `release`:
    - **Required reviewers**: вие (и евентуално втори отговорник). Не включвайте „Prevent self-review“, ако сте
      единственият рецензент — иначе никой няма да може да одобри издание;
    - **Deployment branches and tags**: само избрани, с правила за тагове `php-v*`, `node-v*` и `python-v*`;
    - тук ще добавите тайната `PHP_MIRROR_TOKEN` (раздел 3).

## 2. Огледалото `KrestonBulmar/fakturirane-bg-php`

Огледалото съществува само защото Packagist иска `composer.json` в корена на хранилището. Съдържанието на клона
`main` се **заменя изцяло** при всяко PHP издание със съдържанието на `packages/php/` от монорепото (без история на
монорепото). Всичко, добавено ръчно в огледалото, изчезва при следващото издание.

1. Създайте публично хранилище `fakturirane-bg-php` в `KrestonBulmar` **с начален commit** (отметнете „Add a
   README file“), клон по подразбиране `main`. Началният commit е нужен: действието за split не може да избута
   първия клон в напълно празно хранилище.
2. **Description**: `Read-only split of packages/php/ from KrestonBulmar/fakturirane-bg-sdk. Do not open issues or pull
requests here.` Website: `https://github.com/KrestonBulmar/fakturirane-bg-sdk`.
3. **Settings → General → Features**: изключете **Issues**, **Projects**, **Wiki**, **Discussions** и
   **Pull requests** (GitHub позволява изключване на pull requests от февруари 2026; алтернатива е
   ограничаването им само до collaborators). Изключете и Sponsorships, ако е включено.
4. **Settings → Rules → Rulesets**:
    - branch ruleset за `main`: ограничени промени (restrict updates), забранени force push и изтриване; в bypass
      списъка — само идентичността, която прави push при издание (вашият потребител/ролята Repository admin, ако
      ползвате personal access token; GitHub App-ът, ако ползвате App — раздел 3);
    - tag ruleset за `v*`: ограничени създаване, промяна и изтриване със същия bypass списък. Издаден таг не бива да
      се мести — Packagist и потребителите вече разчитат на него.
5. Не давайте write достъп на други хора до огледалото.
6. Указанието „отворете issue/PR в монорепото“ трябва да живее **в `packages/php/`** (например абзац в
   `packages/php/README.md`; вече е там), защото README-то и шаблоните, добавени директно в огледалото, се изтриват при всяко
   издание. Изключените pull requests са основната защита; текстът е за хората, които стигнат до огледалото.

## 3. Токен за push към огледалото

Работният поток `release-php.yml` избутва в огледалото с тайната `PHP_MIRROR_TOKEN`. Тя трябва да има достъп
**само** до `KrestonBulmar/fakturirane-bg-php` и **само** Contents: Read and write.

### Вариант А: fine-grained personal access token (по-прост)

1. Ако организацията ограничава fine-grained токените, проверете в настройките на организацията (раздел за
   Personal access tokens), че са разрешени; ако се изисква одобрение, одобрете заявката след създаването.
2. **Settings** (на вашия профил) → **Developer settings** → **Personal access tokens** → **Fine-grained tokens** →
   **Generate new token**.
3. Попълнете:
    - **Token name**: `fakturirane-bg-sdk php mirror release`;
    - **Expiration**: 90 дни (или максимума, разрешен от политиката на организацията); запишете датата в календара
      седмица по-рано;
    - **Resource owner**: `KrestonBulmar` (не личния акаунт);
    - **Repository access**: **Only select repositories** → само `fakturirane-bg-php`;
    - **Permissions** → Repository permissions → **Contents: Read and write**. Metadata: Read-only се добавя
      автоматично. Нищо друго.
4. **Generate token**, копирайте стойността веднага (показва се само веднъж).
5. В монорепото: **Settings → Environments → `release` → Environment secrets → Add secret**, име
   `PHP_MIRROR_TOKEN`. Не я записвайте като repository secret — така тя е достъпна само за одобрени от вас
   издания.
6. **Ротация**: преди изтичане създайте нов токен със същите настройки, заменете стойността на тайната, пуснете
   следващото издание (или проверете с pre-release таг) и изтрийте стария токен. При съмнение за изтичане —
   изтрийте токена веднага и създайте нов.

Ограничение: push-овете се записват от вашия потребител, а токенът е обвързан с вашия акаунт.

### Вариант Б: GitHub App (по-надежден)

Подходящ, ако не искате изданията да зависят от личен акаунт и от ръчна ротация.

1. В настройките на организацията → Developer settings → GitHub Apps създайте App (например
   `fakturirane-bg-sdk-release`), без webhook, с Repository permissions **Contents: Read and write** и нищо друго.
2. Инсталирайте го само в `fakturirane-bg-php` („Only select repositories“).
3. Генерирайте private key. В environment `release` на монорепото добавете App ID като variable и private key като
   secret.
4. Добавете App-а в bypass списъците на rulesets на огледалото.
5. Workflow-ът трябва да издава краткотраен токен с `actions/create-github-app-token` (ограничен до
   `fakturirane-bg-php`) и да го подава на split действието вместо `PHP_MIRROR_TOKEN`. Това е малка промяна в
   `release-php.yml`, която трябва да мине през pull request.

## 4. Packagist

Packagist чете огледалото, а не монорепото. Регистрирайте пакета **след първото PHP издание**, защото дотогава в
огледалото няма `composer.json`.

1. Влезте в [packagist.org](https://packagist.org) **чрез GitHub**. Ако акаунтът е свързан отдавна, излезте и
   влезте отново с GitHub, за да дадете актуалните права.
2. Уверете се, че приложението на Packagist в GitHub има достъп до организацията `KrestonBulmar` (в настройките
   на вашия GitHub профил, раздел за упълномощените приложения → Packagist → достъп до организации; ако
   организацията изисква одобрение, одобрете го като owner). Без това автоматичното обновяване не работи за
   хранилища на организацията.
3. **Submit** → URL `https://github.com/KrestonBulmar/fakturirane-bg-php` → Check → Submit. Името на пакета идва
   от `composer.json` (`krestonbulmar/fakturirane-bg`); то не може да се променя след публикуване. Vendor-ът
   `krestonbulmar` става запазен за вашия акаунт; добавете колегите като maintainers от страницата на пакета.
4. На страницата на пакета не трябва да има предупреждение, че пакетът не се обновява автоматично. Ако има:
   използвайте ръчната синхронизация на GitHub акаунта в Packagist или ръчен webhook в огледалото:
    - Payload URL: `https://packagist.org/api/github?username=<вашето Packagist потребителско име>`;
    - Content type: `application/json`;
    - Secret: API токенът от профила ви в Packagist;
    - събития: само `push`.
5. Проверка след първото издание: на страницата на пакета трябва да се появи версия `v0.1.0` (или
   pre-release версията, която сте издали), а `composer require krestonbulmar/fakturirane-bg` в празен проект да
   я инсталира. Клонът `main` се показва като `dev-main`.

## 5. npm

### Scope и акаунт

1. На [npmjs.com](https://www.npmjs.com) създайте (или използвайте съществуваща) **организация `krestonbulmar`**;
   това дава scope `@krestonbulmar`. Безплатният план е достатъчен за публични пакети.
2. В акаунта включете **двуфакторна автентикация** за вход и за запис (security key или authenticator app).
3. Добавете колегите в организацията с минимално нужните роли.

### Първо публикуване и trusted publishing

Trusted publisher се настройва от страницата с настройки на пакета, а тя съществува едва след първото
публикуване. Затова първата версия се публикува ръчно, по безопасна процедура:

1. Вземете чисто копие на монорепото на commit-а, който искате да публикувате (например след сливане на PR-а с
   `0.1.0-alpha.0`; без локални промени).
2. Влезте с `npm login` (с 2FA). Проверете какво ще се публикува:

    ```sh
    cd packages/node
    pnpm install --frozen-lockfile
    pnpm run typecheck && pnpm run test && pnpm run build
    npm pack --dry-run
    ```

3. Публикувайте **pre-release** версия под отделен dist-tag, за да не стане `latest`:

    ```sh
    npm_config_provenance=false pnpm publish --access public --tag next
    ```

    Ръчното публикуване няма provenance — затова е само за първата pre-release версия. (Алтернатива е
    минимален placeholder пакет `0.0.0`, маркиран после като deprecated.)

4. Веднага след това на страницата на пакета → **Settings** → **Trusted Publisher** → GitHub Actions:
    - Organization or user: `KrestonBulmar`;
    - Repository: `fakturirane-bg-sdk`;
    - Workflow filename: `release-node.yml`;
    - Environment name: `release`;
    - **Allowed actions**: оставете и `Allow npm publish`, и `Allow npm dist-tag` **неотметнати** (staged publishing
      only — най-сигурната настройка; всяка нова версия минава през 2FA одобрение в npm).

    npm не проверява настройката при запис; грешките се виждат едва при публикуване. Нова настройка трябва да бъде
    използвана успешно до 2 дни, иначе изтича — пуснете следващия `node-v...` таг в този срок.

5. След първото успешно публикуване от GitHub Actions (и 2FA одобрение на staged версията в npm): **Settings** →
   **Publishing access** → „Require two-factor authentication and disallow tokens“ → **Update Package Settings**.
   Trusted publishing продължава да работи, защото използва OIDC, а не токен.
6. Изтрийте всички npm automation/granular токени, създадени за този пакет, ако има такива.

Изисквания на npm за staged trusted publishing: npm CLI 11.15.0 или по-нов и Node.js 22.14.0 или по-нов,
GitHub-hosted runner. `release-node.yml` използва Node.js 24 и проверява версията на npm преди `npm stage publish`.
Provenance се добавя автоматично за публичен пакет от публично хранилище.

## 5а. PyPI

PyPI позволява trusted publisher да се настрои **преди** първото публикуване („pending publisher“): проектът
`fakturirane-bg` се създава при първото успешно публикуване от GitHub Actions. Не е нужно ръчно качване и не
се създават API токени.

1. Влезте в [pypi.org](https://pypi.org) (създайте акаунт, ако нямате) и включете **двуфакторна автентикация** —
   PyPI я изисква за публикуване. Препоръчително е да ползвате организация в PyPI за `KrestonBulmar`, ако имате
   такава; иначе личният акаунт става собственик на проекта.
2. Профил → **Publishing** → **Add a new pending publisher** → GitHub:
    - PyPI Project Name: `fakturirane-bg`;
    - Owner: `KrestonBulmar`;
    - Repository name: `fakturirane-bg-sdk`;
    - Workflow name: `release-python.yml`;
    - Environment name: `release`.
3. Pending publisher-ът не резервира името, докато проектът не бъде създаден; пуснете първия `python-v...` таг
   скоро след настройката.
4. След първото успешно публикуване проектът се появява под вашия акаунт; добавете колегите от
   **Manage project → Collaborators** с минимално нужната роля. Trusted publisher-ът остава в **Manage project →
   Publishing**; там може да се смени или изтрие.
5. Не създавайте PyPI API токени за този проект. `release-python.yml` използва
   `pypa/gh-action-pypi-publish` (закачен по SHA) с OIDC; attestations се добавят автоматично.

Версии: PyPI използва PEP 440. Таговете и `CHANGELOG.md` остават във вид `0.2.0-rc.1`, а PyPI показва
`0.2.0rc1`; работният поток приема за pre-release само `-alpha.N`, `-beta.N` и `-rc.N`.

## 6. Издаване на версия

Версиите на трите пакета са независими (SemVer). Pre-release суфиксите са `-alpha.N`, `-beta.N`, `-rc.N`.

**Стабилна версия** (без суфикс) може да се издаде само ако `spec/v2.source.json` има `apiReleaseTag`, различен от
`null`, т.е. спецификацията е взета от одобрен таг на API-то. Работните потоци отказват стабилно издание иначе.

### PHP (`php-vX.Y.Z`)

1. В PR: добавете раздел `## [X.Y.Z] - YYYY-MM-DD` най-отгоре в `packages/php/CHANGELOG.md` (под
   `## [Unreleased]`).
   Composer **не** използва поле `version` в `composer.json` — версията идва от тага.
2. Слейте PR-а, изчакайте зелен CI на `main`.
3. Таг от актуалния `main`:

    ```sh
    git checkout main && git pull
    git tag -a php-vX.Y.Z -m "PHP SDK X.Y.Z"
    git push origin php-vX.Y.Z
    ```

4. `release-php.yml`:
    - проверява формата на тага и че съвпада с най-горния запис в `packages/php/CHANGELOG.md`;
    - проверява спецификацията (`scripts/verify-spec.sh --release X.Y.Z`);
    - `composer validate`, `composer install`, `scripts/generate.sh --check`, тестове и статичен анализ на PHP 8.1;
    - чака вашето одобрение в environment `release`;
    - заменя `main` на огледалото със съдържанието на `packages/php/` и създава там таг `vX.Y.Z`;
    - създава GitHub Release `php-vX.Y.Z` в монорепото с бележките от changelog-а.
5. Packagist открива новия таг автоматично; проверете страницата на пакета.

### Node (`node-vX.Y.Z`)

1. В PR: обновете `version` в `packages/node/package.json` и добавете раздел `## [X.Y.Z] - YYYY-MM-DD` в
   `packages/node/CHANGELOG.md`.
2. Слейте, изчакайте зелен CI, пуснете таг:

    ```sh
    git checkout main && git pull
    git tag -a node-vX.Y.Z -m "Node.js SDK X.Y.Z"
    git push origin node-vX.Y.Z
    ```

3. `release-node.yml`:
    - проверява, че тагът съвпада с `packages/node/package.json` и с най-горния запис в
      `packages/node/CHANGELOG.md`;
    - проверява спецификацията;
    - инсталира с `--frozen-lockfile`, `generate:check`, lint, typecheck, тестове, build;
    - чака одобрение в environment `release`;
    - качва пакета в **Staged Packages** на npm с `npm stage publish --ignore-scripts --access public --provenance`
      чрез trusted publishing (OIDC, provenance); pre-release версиите отиват под dist-tag `next`, стабилните — под
      `latest`;
    - създава GitHub Release `node-vX.Y.Z`.
4. Отворете **Staged Packages** на страницата на пакета в [npmjs.com](https://www.npmjs.com/package/@krestonbulmar/fakturirane-bg)
   (или изпълнете `npm stage list` и `npm stage approve <stage-id>`) и одобрете изданието с 2FA, за да стане
   публично.

### Python (`python-vX.Y.Z`)

1. В PR: обновете `version` в `packages/python/pyproject.toml` и добавете раздел `## [X.Y.Z] - YYYY-MM-DD` в
   `packages/python/CHANGELOG.md`.
2. Слейте, изчакайте зелен CI, пуснете таг:

    ```sh
    git checkout main && git pull
    git tag -a python-vX.Y.Z -m "Python SDK X.Y.Z"
    git push origin python-vX.Y.Z
    ```

3. `release-python.yml`:
    - проверява, че тагът съвпада с `packages/python/pyproject.toml` и с най-горния запис в
      `packages/python/CHANGELOG.md`;
    - проверява спецификацията и LICENSE файла;
    - инсталира закачените зависимости (`requirements-dev.txt`), `generate.sh --check`, ruff, mypy, тестове,
      build на sdist и wheel;
    - чака одобрение в environment `release`;
    - публикува в PyPI чрез trusted publishing (OIDC);
    - създава GitHub Release `python-vX.Y.Z`.

Пакетът изисква Python 3.11 или по-нов (`requires-python`); CI го тества на 3.11–3.14, а изданието се строи с
Python 3.14.

### Ако работният поток се провали

- Провал преди одобрението: нищо не е публикувано. Поправете в PR, изтрийте тага локално и в GitHub
  (`git push origin :refs/tags/php-vX.Y.Z`) и го създайте отново от новия commit. Ако не искате да местите таг,
  издайте следващата patch версия.
- Провал след публикуване: не местете тага; издайте нова patch версия.

## 7. Отмяна на лошо издание

Публикувана версия не се „пренаписва“ — издава се поправка и лошата версия се маркира.

### Packagist / Composer

- Издайте поправена версия (`php-vX.Y.(Z+1)`).
- Ако лошата версия е опасна, изтрийте тага `vX.Y.Z` от огледалото (временно през bypass на ruleset-а) и
  обновете пакета в Packagist (бутон за обновяване на страницата му) — версията изчезва от Packagist. Вече
  инсталираните копия и `composer.lock` файловете при потребителите остават.
- Ако целият пакет трябва да бъде изоставен, страницата на пакета в Packagist позволява маркирането му като
  abandoned с предложен заместител.

### npm

- Издайте поправена версия (`node-vX.Y.(Z+1)`); тя става `latest`.
- Маркирайте лошата версия:

    ```sh
    npm deprecate @krestonbulmar/fakturirane-bg@X.Y.Z "Broken release, use X.Y.(Z+1)"
    ```

- Ако `latest` трябва да сочи към по-стара версия, докато поправката е готова:
  `npm dist-tag add @krestonbulmar/fakturirane-bg@<добра версия> latest`.
- `npm unpublish` е ограничен от правилата на npm (кратък срок след публикуване и само при липса на зависими
  пакети) и номерът на версията никога не може да се използва отново. Ползвайте го само за изтекли тайни или
  опасно съдържание; иначе — `deprecate`.

### PyPI

- Издайте поправена версия (`python-vX.Y.(Z+1)`).
- Маркирайте лошата версия като **yanked** (страницата на проекта → Manage → Releases → версията → Yank, с
  причина). pip не я избира, освен ако не е закачена точно; файловете остават достъпни.
- Изтриване на версия в PyPI е необратимо и номерът ѝ не може да се използва отново; ползвайте го само за
  изтекли тайни или опасно съдържание.

## 8. Обновяване на спецификацията от основното хранилище

1. В основното хранилище `KrestonBulmar/fakturirane.bg` документът `apps/resources/openapi/v2.json` се генерира от кода и се
   проверява в CI. За стабилно SDK издание изберете одобрен таг на API-то.
2. Локално, с клонинг на основното хранилище до SDK хранилището (или посочен с `FAKTURIRANE_REPO`):

    ```sh
    git -C ../fakturirane.bg fetch --tags origin
    scripts/fetch-spec.sh <таг или commit>
    scripts/generate.sh
    ```

    `fetch-spec.sh` чете файла с `git show`, без да пипа работното дърво на основното хранилище, и презаписва
    `spec/v2.json` и `spec/v2.source.json` (commit, таг, sha256). Ако ref-ът е таг, той се записва в
    `apiReleaseTag`; иначе стойността е `null` и са разрешени само pre-release издания.

3. Прегледайте разликата в генерирания код, обновете фасадите, тестовете и changelog-ите на засегнатите пакети.
4. PR с commit-и `feat(spec): …`/`chore(spec): …` за спецификацията и отделни commit-и със scope
   `php`/`node`/`python` за пакетите. `Spec drift`, `PHP package`, `Node package` и `Python package` проверяват, че генерираният код съответства на
   спецификацията.
5. След сливане издайте пакетите по раздел 6. Несъвместима промяна в API-то изисква нова major версия на
   засегнатия пакет (или minor, докато версията е `0.x`).
