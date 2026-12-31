# PHP License Watcher

Supervision des serveurs de licences FlexLM (`lmutil`) et Mathematica (`monitorlm`) : état des serveurs, occupation des licences, utilisateurs, historique, dates d'expiration et alertes par courriel.

Ce dépôt est une version mise à jour pour **PHP 8.4**, sécurisée, avec une interface en français qui ne charge **aucune ressource sur Internet**. Documentation d'origine et installation sous Linux : [README.en.md](README.en.md).

## Sommaire

1. [Prérequis](#1-prérequis)
2. [Installer WampServer](#2-installer-wampserver)
3. [Copier l'application](#3-copier-lapplication)
4. [Régler PHP](#4-régler-php)
5. [Créer la base de données](#5-créer-la-base-de-données)
6. [Configurer l'application](#6-configurer-lapplication)
7. [Mettre le site en ligne](#7-mettre-le-site-en-ligne)
8. [Créer les tâches périodiques](#8-créer-les-tâches-périodiques)
9. [Premiers réglages dans l'interface](#9-premiers-réglages-dans-linterface)
10. [Alertes par courriel](#10-alertes-par-courriel)
11. [Sauvegarde, mise à jour, désinstallation](#11-sauvegarde-mise-à-jour-désinstallation)
12. [Dépannage](#12-dépannage)

## 1. Prérequis

| Élément | Version |
|---|---|
| Système | Windows Server 2025 (64 bits) |
| WampServer | **3.4.5, 64 bits** |
| PHP (fourni par WampServer) | **8.4.29** (minimum 8.4.27 : les versions antérieures ont des failles critiques) |
| Apache (fourni) | 2.4.72 |
| MariaDB (fournie) | 11.4.14 |

Rien d'autre n'est à installer : PHPMailer, jQuery et Chart.js sont inclus dans ce dépôt.

Il faut aussi, propres à votre site :

- les programmes `lmutil.exe` (FlexLM) et/ou `monitorlm.exe` (Mathematica), fournis avec les logiciels sous licence ou leur serveur de licences ;
- un compte administrateur sur le serveur.

Aucun nom DNS ni modification du fichier `hosts` n'est nécessaire : le site s'ouvre avec le **nom Windows du serveur** (commande `hostname`) ou son adresse IP, à l'adresse `http://NOM_DU_SERVEUR/phplw/`.

Toutes les commandes se tapent dans **PowerShell ouvert en tant qu'administrateur**.

Arborescence utilisée :

```
C:\wamp64                 WampServer
C:\wamp64\www\phplw       l'application (ce dépôt)
C:\wamp64\alias\phplw.conf  publication du site
C:\phplw\lmtools          lmutil.exe, monitorlm.exe
C:\phplw\tls              certificat HTTPS
C:\phplw\logs             journaux
C:\phplw\cache            dates d'expiration collectées
C:\phplw\backup           sauvegardes
```

Le dossier `C:\phplw` reste volontairement hors de `www` : il ne doit pas être accessible par le web.

## 2. Installer WampServer

1. Téléchargez l'installateur complet **WampServer 3.4.5 64 bits** depuis <https://wampserver.aviatechno.net>.
2. Installez d'abord les redistribuables Microsoft Visual C++ demandés par l'installateur.
3. Installez WampServer dans `C:\wamp64`. Choisissez **MariaDB** (MySQL est inutile).
4. Lancez WampServer : l'icône près de l'horloge doit devenir **verte**.
5. Icône WampServer > **PHP** > **Version** : sélectionnez **8.4.29**.
6. Icône WampServer > **MariaDB** : notez le **port** (3306 ou 3307). S'il diffère de 3306, il faudra l'indiquer à l'étape 6.

Si un autre programme occupe le port 80 (par exemple IIS), arrêtez-le : `Stop-Service W3SVC; Set-Service W3SVC -StartupType Disabled`.

WampServer est conçu pour le développement : réservez ce serveur au réseau interne, **ne l'exposez pas sur Internet** (les pages affichent des noms d'utilisateurs et de postes), et maintenez-le à jour.

## 3. Copier l'application

1. Téléchargez le dépôt : <https://github.com/jbilloue/phpLicenseWatcher/archive/refs/heads/master.zip>.
2. Débloquez l'archive, puis décompressez-la (adaptez le chemin de téléchargement) :

```powershell
Unblock-File "$HOME\Downloads\phpLicenseWatcher-master.zip"
Expand-Archive "$HOME\Downloads\phpLicenseWatcher-master.zip" C:\wamp64\www
Rename-Item C:\wamp64\www\phpLicenseWatcher-master phplw
New-Item -ItemType Directory -Force C:\phplw\lmtools, C:\phplw\tls, C:\phplw\logs, C:\phplw\cache, C:\phplw\backup
```

3. Copiez `lmutil.exe` (et `monitorlm.exe`) dans `C:\phplw\lmtools`.

Le dossier doit s'appeler exactement `phplw`. **Faites l'étape 7.2 avant d'ouvrir le serveur au réseau** : la configuration Apache qu'elle installe interdit l'accès à `config.php` et au code.

## 4. Régler PHP

Deux fichiers se trouvent dans `C:\wamp64\bin\php\php8.4.29\` :

- `php.ini`, utilisé par les tâches périodiques ;
- `phpForApache.ini`, utilisé par le site web.

Ouvrez-les avec le Bloc-notes et vérifiez, **dans les deux** (retirez le `;` en début de ligne si besoin) :

```ini
extension=mysqli
extension=openssl
extension=mbstring
date.timezone = "Europe/Paris"
```

Dans `phpForApache.ini` uniquement :

```ini
display_errors = Off
log_errors = On
expose_php = Off
```

## 5. Créer la base de données

```powershell
cd C:\wamp64\bin\mariadb\mariadb11.4.14\bin
```

Ajoutez `-P 3307` (ou votre port) aux commandes `mariadb.exe` et `mariadb-dump.exe` de ce guide si le port n'est pas 3306.

1. **Mot de passe de `root`** (vide par défaut ; à la demande du mot de passe actuel, appuyez sur Entrée) :

```powershell
.\mariadb.exe -u root -p -e "ALTER USER 'root'@'localhost' IDENTIFIED BY 'MOT_DE_PASSE_ROOT';"
```

2. **Compte de l'application.** Ouvrez `C:\wamp64\www\phplw\scripts\windows\create-database-user.sql`, remplacez les deux `CHANGE_ME` par un mot de passe fort, enregistrez, puis :

```powershell
.\mariadb.exe -u root -p -e "source C:/wamp64/www/phplw/scripts/windows/create-database-user.sql"
```

3. **Tables** (première installation uniquement : cette commande **efface** les tables existantes) :

```powershell
.\mariadb.exe -u root -p licenses -e "source C:/wamp64/www/phplw/database/phplicensewatcher.maria.sql"
```

4. Remettez `CHANGE_ME` dans le fichier SQL, pour ne pas y laisser le mot de passe.

## 6. Configurer l'application

```powershell
Copy-Item C:\wamp64\www\phplw\sample-config.php C:\wamp64\www\phplw\config.php
notepad C:\wamp64\www\phplw\config.php
```

Modifiez ces lignes. La ligne `$lmutil_binary` active doit être celle de Windows (le fichier d'exemple contient un chemin Linux) :

```php
$lmutil_binary='C:\phplw\lmtools\lmutil.exe';
$monitorlm_binary='C:\phplw\lmtools\monitorlm.exe';   // seulement pour Mathematica
$cache_dir="C:/phplw/cache/";

$db_hostname="127.0.0.1";          // "127.0.0.1:3307" si le port est 3307
$db_username="phplw";
$db_password="le mot de passe choisi à l'étape 5";
$db_database="licenses";

$collection_interval=10;           // minutes entre deux collectes
$obfuscation_key="une longue chaîne aléatoire";
$debug=0;
```

Pour obtenir une chaîne aléatoire : `[guid]::NewGuid().ToString('N')`.

Autres réglages utiles :

| Variable | Effet |
|---|---|
| `$lead_time` | Nombre de jours avant expiration à partir duquel une licence est signalée |
| `$license_details_show_user`, `$license_details_show_computer` | `Visibility::Show`, `Hide` (masqué) ou `Obfuscate` (pseudonymisé) |
| `$admin_users` | Limite l'administration à certains comptes, par exemple `array("admin")` |
| `$admin_auth_required` | Laissez `true` |

## 7. Mettre le site en ligne

### 7.1 Compte d'accès à l'administration

```powershell
C:\wamp64\bin\apache\apache2.4.72\bin\htpasswd.exe -B -c C:\phplw\phplw.htpasswd admin
```

Pour ajouter un autre compte, relancez la commande **sans `-c`**.

### 7.2 Publier l'application

```powershell
Copy-Item C:\wamp64\www\phplw\scripts\windows\phplw-alias.conf C:\wamp64\alias\phplw.conf
notepad C:\wamp64\alias\phplw.conf
```

Adaptez les deux lignes `Require ip` aux **plages d'adresses de votre réseau**. Les valeurs fournies sont des plages privées : elles ne conviennent pas si vos postes ont des adresses publiques.

Puis vérifiez la syntaxe et redémarrez Apache :

```powershell
C:\wamp64\bin\apache\apache2.4.72\bin\httpd.exe -t
Restart-Service wampapache64
```

La première commande doit répondre `Syntax OK`. WampServer charge automatiquement les fichiers du dossier `alias` ; il n'y a ni `httpd.conf` ni hôte virtuel à modifier.

Sur le serveur, ouvrez `http://localhost/phplw/`. Vérifiez aussi que `http://localhost/phplw/config.php` répond « 404 » et `http://localhost/PHPLW/README.md` « 403 ».

### 7.3 Démarrage automatique et pare-feu

```powershell
Get-Service wamp*
Set-Service wampapache64  -StartupType Automatic
Set-Service wampmariadb64 -StartupType Automatic
New-NetFirewallRule -DisplayName "phpLicenseWatcher" -Direction Inbound -Protocol TCP -LocalPort 80,443 -Action Allow -Profile Domain,Private
```

Utilisez les noms de services affichés par la première commande s'ils diffèrent. Si le réseau du serveur est classé « Public » (`Get-NetConnectionProfile`), ajoutez `Public` au paramètre `-Profile`.

### 7.4 Adresse du site et contrôle

```powershell
hostname
Get-NetIPAddress -AddressFamily IPv4 | Select-Object IPAddress, InterfaceAlias
```

Depuis un poste du réseau, ouvrez `http://NOM_DU_SERVEUR/phplw/admin/check_installation.php` (ou avec l'adresse IP) et connectez-vous avec le compte créé au 7.1. Toutes les lignes doivent indiquer **OK** (la ligne `monitorlm` peut être en échec si vous n'avez pas Mathematica).

### 7.5 HTTPS (fortement recommandé)

En HTTP, le mot de passe d'administration circule en clair sur le réseau.

1. **Certificat.** Avec un certificat de votre autorité (DSI), copiez-le sous `C:\phplw\tls\server.crt` et sa clé sous `server.key`. Sinon, remplacez `licences.example.local` (2 fois) par le nom du serveur dans `C:\wamp64\www\phplw\scripts\windows\certificate.cnf`, puis :

```powershell
C:\wamp64\bin\apache\apache2.4.72\bin\openssl.exe req -x509 -newkey rsa:2048 -nodes -days 825 -config C:\wamp64\www\phplw\scripts\windows\certificate.cnf -keyout C:\phplw\tls\server.key -out C:\phplw\tls\server.crt
```

2. Dans `C:\wamp64\bin\apache\apache2.4.72\conf\httpd.conf`, retirez le `#` devant `LoadModule ssl_module` et `LoadModule socache_shmcb_module`, et ajoutez `Listen 443` après les lignes `Listen` existantes.
3. Ajoutez à la fin de `conf\extra\httpd-vhosts.conf` le contenu de `scripts\windows\phplw-https.conf`, en remplaçant `SERVER` par le nom du serveur.
4. Dans `C:\wamp64\alias\phplw.conf`, retirez le `#` devant `SSLRequireSSL` : l'administration n'est alors accessible qu'en HTTPS.
5. `httpd.exe -t`, puis `Restart-Service wampapache64`. L'adresse devient `https://NOM_DU_SERVEUR/phplw/`.

Avec un certificat auto-signé, importez `server.crt` (jamais la clé) dans les « Autorités de certification racines de confiance » des postes clients pour éviter l'avertissement.

## 8. Créer les tâches périodiques

Sous Windows, le Planificateur de tâches remplace `cron`.

| Tâche | Script | Fréquence | Rôle |
|---|---|---|---|
| `Usage` | `license_util.php` | toutes les 10 minutes | état des serveurs, utilisation, dates d'expiration |
| `Cache` | `license_cache.php` | chaque jour à 00 h 15 | nombre de licences disponibles |
| `Alert` | `license_alert.php` | chaque lundi à 06 h 00 | courriel d'alerte d'expiration |

### 8.1 Méthode automatique (recommandée)

```powershell
cd C:\wamp64\www\phplw\scripts\windows
powershell -ExecutionPolicy Bypass -File .\check-prerequisites.ps1 -PhpDir C:\wamp64\bin\php\php8.4.29
powershell -ExecutionPolicy Bypass -File .\install-tasks.ps1 -PhpDir C:\wamp64\bin\php\php8.4.29
```

Le premier script contrôle l'installation sans rien modifier. Le second :

- réserve `C:\wamp64\www\phplw` et `C:\phplw` aux administrateurs, à SYSTEM et à SERVICE LOCAL (qui peut écrire dans `logs` et `cache`) ;
- crée les trois tâches dans le dossier `\phpLicenseWatcher\`, exécutées par SERVICE LOCAL, même sans session ouverte.

Si `$collection_interval` n'est pas 10, ajoutez `-Interval N`.

**Ajoutez d'abord au moins un serveur de licences** ([étape 9](#9-premiers-réglages-dans-linterface), point 1), puis lancez les premières collectes :

```powershell
Start-ScheduledTask -TaskPath '\phpLicenseWatcher\' -TaskName Usage
Start-Sleep 30
Start-ScheduledTask -TaskPath '\phpLicenseWatcher\' -TaskName Cache
Start-Sleep 30
Start-ScheduledTask -TaskPath '\phpLicenseWatcher\' -TaskName Usage
Get-Content C:\phplw\logs\license_util.log -Tail 10
```

Chaque exécution doit être notée `exit=0`. La première collecte crée les fonctionnalités, `Cache` enregistre leur nombre de licences.

Apache installé par WampServer s'exécute sous SYSTEM et conserve donc ses accès. Si vous lui avez donné un autre compte, accordez-lui la lecture de ces deux dossiers et l'écriture dans `C:\phplw\logs`.

### 8.2 Méthode manuelle (si les scripts sont bloqués)

Ouvrez `taskschd.msc`, puis **Créer une tâche…** (et non « tâche de base ») pour chacune des trois :

| Onglet | Réglage |
|---|---|
| Général | Nom `Usage` ; **Modifier l'utilisateur** > `SERVICE LOCAL` (`LOCAL SERVICE`) |
| Déclencheurs | `Usage` : une fois, à 00:00, répéter toutes les 10 minutes, durée illimitée. `Cache` : tous les jours à 00:15. `Alert` : chaque lundi à 06:00 |
| Actions | Programme : `C:\wamp64\bin\php\php8.4.29\php.exe` ; arguments : `C:\wamp64\www\phplw\web\admin\license_util.php` (ou `license_cache.php`, `license_alert.php`) |
| Paramètres | « Exécuter dès que possible si un démarrage planifié est manqué » ; arrêter après 30 minutes ; ne pas démarrer une nouvelle instance |

Donnez ensuite les droits d'écriture à la tâche :

```powershell
icacls C:\phplw\cache /grant "*S-1-5-19:(OI)(CI)M"
```

Avec cette méthode, il n'y a pas de journal dans `C:\phplw\logs`, et les droits des dossiers ne sont pas restreints : par défaut, tout utilisateur local peut alors y lire `config.php`. Restreignez-les :

```powershell
foreach ($d in "C:\wamp64\www\phplw", "C:\phplw") {
    icacls $d /inheritance:r /grant:r "*S-1-5-18:(OI)(CI)F" "*S-1-5-32-544:(OI)(CI)F" "*S-1-5-19:(OI)(CI)RX"
}
icacls C:\phplw\cache /grant "*S-1-5-19:(OI)(CI)M"
```

## 9. Premiers réglages dans l'interface

1. **Administration > Serveurs > Nouveau serveur** : nom au format `port@machine` (par exemple `27000@lic-serveur`), libellé, type (flexlm ou mathematica), « Serveur actif ».
2. Lancez la tâche `Usage` (ou attendez 10 minutes), puis `Cache`, puis `Usage` (commandes à l'étape 8.1).
3. **Administration > Fonctionnalités** : choisissez celles à afficher et à suivre.

La **Vue d'ensemble** indique l'état de chaque serveur :

| Pictogramme | Signification |
|---|---|
| Rond vert avec coche | En ligne |
| Triangle orange | Démon vendeur arrêté |
| Octogone rouge avec croix | Hors ligne |
| Rond gris avec « ? » | Pas encore interrogé |
| Rond gris avec horloge | Données anciennes : la tâche `Usage` ne tourne plus |

Les chiffres de cette page proviennent de la dernière collecte. Le bouton **Interroger** d'un serveur lance immédiatement cette collecte pour lui seul (au plus une fois toutes les 15 secondes) ; il est accessible à toute personne autorisée à voir la page. La liste des utilisateurs d'un serveur (lien « Utilisateurs ») est interrogée en direct.

Si le serveur de licences a un pare-feu, autorisez depuis ce serveur le port de `lmgrd` **et** celui du démon vendeur.

## 10. Alertes par courriel

Dans `config.php` :

```php
$smtp_host="smtp.example.org";
$smtp_port="587";
$smtp_tls="starttls";          // "smtps" (port 465), "starttls" (587) ou "none" (sans chiffrement ni authentification)
$smtp_login="compte";
$smtp_password="mot de passe";
$notify_address="destinataire@example.org";
$reply_address="expediteur@example.org";
$send_email_notifications=1;
```

Envoi d'un message d'essai :

```powershell
C:\wamp64\bin\php\php8.4.29\php.exe C:\wamp64\www\phplw\web\admin\license_alert.php --test
```

En cas d'erreur de certificat, indiquez dans `php.ini` un fichier d'autorités de certification : `openssl.cafile="C:/phplw/tls/cacert.pem"`.

## 11. Sauvegarde, mise à jour, désinstallation

**Sauvegarde** (base et configuration) :

```powershell
C:\wamp64\bin\mariadb\mariadb11.4.14\bin\mariadb-dump.exe -u root -p --single-transaction -r C:\phplw\backup\licenses.sql licenses
Copy-Item C:\wamp64\www\phplw\config.php, C:\phplw\phplw.htpasswd C:\phplw\backup\
```

**Mise à jour** :

1. Sauvegardez, puis suspendez les tâches : `Get-ScheduledTask -TaskPath '\phpLicenseWatcher\' | Disable-ScheduledTask`.
2. Déplacez `C:\wamp64\www\phplw` vers `C:\phplw\backup\ancien`, installez la nouvelle version comme à l'étape 3, recopiez-y `config.php`.
3. Relancez `install-tasks.ps1` (étape 8.1) : il réactive les tâches.

Depuis une version d'origine du logiciel, appliquez d'abord les fichiers manquants de `database\migrations\`.

**Après un changement de version de PHP ou d'Apache** dans WampServer : reprenez l'étape 4, adaptez les chemins et relancez `install-tasks.ps1` avec le nouveau `-PhpDir`.

**Désinstallation** :

```powershell
Get-ScheduledTask -TaskPath '\phpLicenseWatcher\' | Unregister-ScheduledTask -Confirm:$false
Remove-NetFirewallRule -DisplayName "phpLicenseWatcher"
```

Supprimez ensuite `C:\wamp64\alias\phplw.conf` (et le bloc HTTPS dans `httpd-vhosts.conf`), la base `licenses`, puis les dossiers `C:\wamp64\www\phplw` et `C:\phplw`.

## 12. Dépannage

| Symptôme | À vérifier |
|---|---|
| Page « Not Found » sur `/phplw/` | Fichier `C:\wamp64\alias\phplw.conf` présent, Apache redémarré, dossier nommé `phplw` |
| L'icône WampServer reste orange | Un service n'a pas démarré : port 80 ou 443 déjà pris, ou erreur signalée par `httpd.exe -t` |
| Page inaccessible depuis un poste | Pare-feu (7.3), essai avec l'adresse IP, plages `Require ip` (7.2) |
| `403` sur l'administration | Fichier `phplw.htpasswd`, comptes listés dans `$admin_users` |
| Erreur de base de données | Port et mot de passe dans `config.php`, service MariaDB démarré |
| `Access denied` pour `phplw` après une réinstallation | Le compte existait déjà et garde son ancien mot de passe : `ALTER USER 'phplw'@'localhost' IDENTIFIED BY '…';` (idem pour `'phplw'@'127.0.0.1'`) |
| Tous les serveurs « Hors ligne » | Chemin de `lmutil.exe` dans `config.php` (un chemin avec `/` faisait afficher l'aide de `lmutil` dans les versions précédentes), pare-feu du serveur de licences. Essai : `C:\phplw\lmtools\lmutil.exe lmstat -a -c 27000@lic-serveur` |
| `No license server answered`, ou `Features table has no records` (ancienne version) | Serveur ajouté et actif (étape 9), nom au format `port@machine`, essai `lmutil.exe lmstat` ci-dessus |
| Message `Xdebug: [Log Files] … could not be opened` | Sans effet sur la collecte |
| « Données anciennes » | Planificateur de tâches et `C:\phplw\logs\license_util.log` |
| Dates d'expiration absentes | Droit d'écriture sur `C:\phplw\cache` |
| Courriel non envoyé | Essai de l'étape 10 avec `--debug` en plus de `--test` |

Journaux : `C:\phplw\logs\` (tâches et Apache), `C:\wamp64\logs\php_error.log` (PHP).

## Licence

Voir [LICENSE](LICENSE). jQuery, Chart.js et PHPMailer sont fournis avec leurs licences respectives.
