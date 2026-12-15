# Ecowitt Multi-Target Gateway

**Language / Sprache / Язык / 语言 / Langue:**  
[🇬🇧 English](#english) | [🇩🇪 Deutsch](#deutsch) | [🇷🇺 Русский](#русский) | [🇨🇳 中文](#中文) | [🇫🇷 Français](#français)

---

<a name="english"></a>
## 🇬🇧 English

* **Ecowitt Gateway in Live Operation:** [https://ecowitt.zewn.org](https://ecowitt.zewn.org)
* **Main Website:** [https://www.zewn.org](https://www.zewn.org)
* **Admin Support:** [support@zewn.org](mailto:support@zewn.org)

### Overview
The gateway was built so that multiple IoT devices can register themselves without requiring significant external administrative effort. All forwarding targets can be created independently by the user. Even the free custom port can be configured multiple times, allowing new weather portals to be added without much effort. However, the prerequisite is that the target portal can receive either the **Ecowitt protocol** or the **Weather Underground (Wunderground) protocol**.

The IoT device itself triggers the distribution upon sending data, which is why this gateway operates completely **without cron jobs**.

### Installation & Setup
1. **Upload Core Files:**  
   Upload the `index.php` and `post.php` files into your `html` directory with `chmod 755`.
2. **Create Directory Structure:**  
   Create the following subdirectories and make sure all files and folders use `chmod 755`:
   * `config/`
   * `config/cache/`
   * `config/status/`
3. **Protect Configuration Directory:**  
   The `config/` subdirectory **must** be protected against external access using an `.htaccess` file (e.g., `Deny from all` or `Require all denied`) to shield the configuration files from unauthorized viewing. Passwords for registering an IoT device are stored there encrypted.
4. **Automatic Initialization:**  
   When the first IoT device registers via the web interface, the required configuration files are created automatically.
5. **IoT Device Configuration:**  
   Configure your IoT weather station to send its custom server data to:
   * **Server / Endpoint:** `https://ecowitt.zewn.org/post.php` *(or your own domain)*
   * **Port:** `80` *(or `443` for HTTPS, depending on your device's firmware)*
   * **Interval:** `60` seconds

### How It Works
An IoT device sends its telemetry data to `post.php`, which immediately takes over the task of processing the weather data according to the individual station configuration and forwarding it to all configured weather portals.

[⬆️ Back to Top](#ecowitt-multi-target-gateway)

---

<a name="deutsch"></a>
## 🇩🇪 Deutsch

* **Ecowitt-Gateway im Livebetrieb:** [https://ecowitt.zewn.org](https://ecowitt.zewn.org)
* **Hauptseite:** [https://www.zewn.org](https://www.zewn.org)
* **Admin-Support:** [support@zewn.org](mailto:support@zewn.org)

### Überblick
Das Gateway wurde so gebaut, dass sich mehrere IoT-Geräte selbst registrieren können, ohne großen Administrationsaufwand von außen zu verursachen. Alle Weiterleitungsziele können vom Nutzer selbst angelegt werden. Auch der freie Custom-Port kann mehrfach angelegt werden, sodass neue Wetterportale ohne großen Aufwand hinzugefügt werden können. Voraussetzung ist hier allerdings, dass entweder das **Ecowitt-Protokoll** oder das **Wunderground-Protokoll** empfangen werden kann.

Das IoT-Gerät selbst stößt die Verteilung bei jeder Datenübertragung an – deshalb kommt dieses Gateway komplett **ohne Cronjobs** aus.

### Installation & Einrichtung
1. **Hauptdateien hochladen:**  
   Laden Sie die Dateien `index.php` und `post.php` in das `html`-Verzeichnis mit `chmod 755`.
2. **Ordnerstruktur erstellen:**  
   Erstellen Sie die folgenden Unterordner und achten Sie darauf, alle Dateien und Verzeichnisse mit `chmod 755` abzulegen:
   * `config/`
   * `config/cache/`
   * `config/status/`
3. **Konfigurationsverzeichnis schützen:**  
   Der Unterordner `config/` **muss** vor dem Zugriff von außen mit einer `.htaccess`-Datei geschützt werden (z. B. `Require all denied`), um die Konfigurationsdateien vor fremden Einblicken zu bewahren. Die Passwörter für die Registrierung eines IoT-Geräts werden dort verschlüsselt abgelegt.
4. **Automatische Initialisierung:**  
   Durch die Registrierung des ersten IoT-Geräts werden die Konfigurationsdateien automatisch angelegt.
5. **IoT-Gerät konfigurieren:**  
   Das IoT-Gerät selbst muss im Customized-Server-Menü auf folgende Parameter eingestellt werden:
   * **Server / Ziel:** `https://ecowitt.zewn.org/post.php` *(bzw. Ihre eigene Domain)*
   * **Port:** `80` *(bzw. `443` bei HTTPS, je nach Firmware)*
   * **Intervall:** `60` Sekunden

### Funktionsweise
Ein IoT-Gerät sendet seine Wetterdaten an die `post.php`. Diese übernimmt direkt die Aufgabe, die Daten entsprechend der persönlichen Konfiguration abzuarbeiten und an alle hinterlegten Wetterdienste weiterzuverteilen.

[⬆️ Nach oben](#ecowitt-multi-target-gateway)

---

<a name="русский"></a>
## 🇷🇺 Русский

* **Шлюз Ecowitt в рабочем режиме (Live):** [https://ecowitt.zewn.org](https://ecowitt.zewn.org)
* **Главный сайт:** [https://www.zewn.org](https://www.zewn.org)
* **Поддержка администратора:** [support@zewn.org](mailto:support@zewn.org)

### Обзор
Шлюз разработан таким образом, чтобы несколько IoT-устройств могли регистрироваться самостоятельно без значительных усилий по внешнему администрированию. Все целевые сервисы для пересылки данных могут создаваться пользователями самостоятельно. Свободный пользовательский порт (Custom Port) также можно настраивать многократно, что позволяет без труда добавлять новые метеорологические порталы. Единственным условием является поддержка принимающей стороной протокола **Ecowitt** или протокола **Wunderground**.

Само IoT-устройство инициирует распределение данных при каждой отправке, поэтому данный шлюз работает полностью **без cron-задач (cronjobs)**.

### Установка и настройка
1. **Загрузка основных файлов:**  
   Загрузите файлы `index.php` и `post.php` в директорию `html` с правами доступа `chmod 755`.
2. **Создание структуры каталогов:**  
   Создайте следующие подкаталоги и убедитесь, что все файлы и папки имеют права `chmod 755`:
   * `config/`
   * `config/cache/`
   * `config/status/`
3. **Защита каталога конфигурации:**  
   Подкаталог `config/` **должен** быть защищен от внешнего доступа с помощью файла `.htaccess` (например, `Require all denied`), чтобы скрыть файлы конфигурации от посторонних глаз. Пароли для регистрации IoT-устройств хранятся там в зашифрованном виде.
4. **Автоматическая инициализация:**  
   При регистрации первого IoT-устройства конфигурационные файлы создаются автоматически.
5. **Настройка IoT-устройства:**  
   Настройте отправку данных на самом IoT-устройстве следующим образом:
   * **Сервер / Адрес:** `https://ecowitt.zewn.org/post.php` *(или ваш собственный домен)*
   * **Порт:** `80` *(или `443` для HTTPS в зависимости от прошивки)*
   * **Интервал:** `60` секунд

### Принцип работы
IoT-устройство отправляет метеоданные на скрипт `post.php`, который берет на себя задачу обработки погодных данных в соответствии с индивидуальными настройками и их дальнейшей рассылки по выбранным порталам.

[⬆️ Наверх](#ecowitt-multi-target-gateway)

---

<a name="中文"></a>
## 🇨🇳 中文

* **Ecowitt 网关在线运行演示：** [https://ecowitt.zewn.org](https://ecowitt.zewn.org)
* **官方网站：** [https://www.zewn.org](https://www.zewn.org)
* **管理员支持邮箱：** [support@zewn.org](mailto:support@zewn.org)

### 概述
本网关的设计初衷是让多个物联网（IoT）设备能够自行注册，无需繁琐的外部管理操作。所有转发目标均可由用户自主创建。即使是免费的自定义端口（Custom Port）也可以多次配置，从而轻松接入新的气象平台。前提条件是目标平台必须支持接收 **Ecowitt 协议** 或 **Wunderground 协议**。

物联网设备在发送数据时会自动触发数据分发机制，因此本网关**完全无需依赖 Cron 定时任务（Cronjobs）**即可运行。

### 安装与配置
1. **上传核心文件：**  
   将 `index.php` 和 `post.php` 文件上传至 `html` 目录，并设置权限为 `chmod 755`。
2. **创建目录结构：**  
   创建以下子目录，并确保所有文件和目录的权限均为 `chmod 755`：
   * `config/`
   * `config/cache/`
   * `config/status/`
3. **保护配置目录：**  
   `config/` 子目录**必须**通过 `.htaccess` 文件（例如 `Require all denied`）禁止外部直接访问，以防止配置文件泄露。用于注册物联网设备的密码均以加密形式存储在该目录中。
4. **自动初始化：**  
   当第一个物联网设备完成注册时，系统将自动创建所需的配置文件。
5. **物联网设备端设置：**  
   在物联网气象站的自定义服务器（Customized Server）中配置以下参数：
   * **服务器地址：** `https://ecowitt.zewn.org/post.php` *（或您自己的域名）*
   * **端口：** `80` *（若设备固件支持 HTTPS，也可使用 `443`）*
   * **上传间隔：** `60` 秒

### 工作原理
物联网设备将气象数据发送至 `post.php`，该脚本随即根据用户的个性化配置处理气象数据，并将其自动分发至各个目标气象平台。

[⬆️ 返回顶部](#ecowitt-multi-target-gateway)

---

<a name="français"></a>
## 🇫🇷 Français

* **Passerelle Ecowitt en fonctionnement réel (Live) :** [https://ecowitt.zewn.org](https://ecowitt.zewn.org)
* **Site principal :** [https://www.zewn.org](https://www.zewn.org)
* **Support administrateur :** [support@zewn.org](mailto:support@zewn.org)

### Présentation
La passerelle a été conçue pour permettre à plusieurs appareils IoT de s'enregistrer eux-mêmes sans nécessiter d'efforts d'administration externe importants. Toutes les destinations de transfert peuvent être créées de manière autonome. Même le port personnalisé libre (Custom Port) peut être configuré plusieurs fois, ce qui permet d'ajouter facilement de nouveaux portails météo. La seule condition requise est que le portail cible puisse recevoir soit le **protocole Ecowitt**, soit le **protocole Wunderground**.

L'appareil IoT déclenche lui-même la distribution lors de l'envoi des données ; cette passerelle fonctionne donc entièrement **sans tâches cron (cronjobs)**.

### Installation et configuration
1. **Téléverser les fichiers principaux :**  
   Placez les fichiers `index.php` et `post.php` dans le répertoire `html` avec les permissions `chmod 755`.
2. **Créer l'arborescence des dossiers :**  
   Créez les sous-dossiers suivants et veillez à appliquer `chmod 755` à tous les fichiers et répertoires :
   * `config/`
   * `config/cache/`
   * `config/status/`
3. **Protéger le répertoire de configuration :**  
   Le sous-dossier `config/` **doit** être protégé contre tout accès externe à l'aide d'un fichier `.htaccess` (par exemple `Require all denied`) afin de protéger les fichiers de configuration contre toute consultation non autorisée. Les mots de passe d'enregistrement des appareils IoT y sont stockés de manière chiffrée.
4. **Initialisation automatique :**  
   Lors de l'enregistrement du premier appareil IoT, les fichiers de configuration sont créés automatiquement.
5. **Configuration de l'appareil IoT :**  
   Configurez votre station météo IoT pour qu'elle envoie ses données vers :
   * **Serveur / Endpoint :** `https://ecowitt.zewn.org/post.php` *(ou votre propre domaine)*
   * **Port :** `80` *(ou `443` pour HTTPS selon le firmware)*
   * **Intervalle :** `60` secondes

### Fonctionnement
L'appareil IoT envoie ses données météorologiques à `post.php`, qui se charge immédiatement de les traiter selon la configuration personnelle de la station et de les redistribuer vers les différents portails météo configurés.

[⬆️ Haut de page](#ecowitt-multi-target-gateway)
