# LAETITIA MIKROTIK MANAGER — V1.2

Application PHP 7.4+ / XAMPP pour administrer un MikroTik RouterOS via API.

## Nouveautés V1.2 — assistant de configuration automatique

- Un menu unique « Configuration automatique » pour guider les opérations dans l'ordre.
- Analyse réseau en lecture seule : interfaces, Wi-Fi, bridges, ports, IP, routes, DHCP, Hotspot, NAT et pare-feu.
- Contrôle des prérequis et affichage des erreurs de lecture RouterOS.
- Sauvegarde RouterOS déclenchée uniquement après confirmation explicite, puis vérification du fichier sur le routeur.
- Journalisation de l'analyse et de la sauvegarde.
- Les fonctions existantes de découverte, gestion Hotspot, portail, tickets et ventes sont conservées.

## Sécurité et limites de cette version

La V1.2 ne modifie pas encore automatiquement le Wi-Fi, le bridge, les adresses IP, le DHCP, le WAN, le NAT, le pare-feu ou le Hotspot. L'assistant prépare le contrôle et la sauvegarde, mais bloque volontairement l'application des changements tant que les paramètres exacts du réseau et les chemins RouterOS propres au matériel n'ont pas été validés. Cela évite de couper l'accès au routeur ou de rendre le réseau inaccessible.

Aucune configuration existante n'est supprimée. La sauvegarde est créée sur le MikroTik et reste dans ses fichiers ; elle n'est pas téléchargée sur le PC.

## Installation / mise à jour

1. Faire une copie du dossier actuel `C:\xampp\htdocs\routeur`.
2. Extraire le dossier `routeur` de ce ZIP dans `C:\xampp\htdocs\routeur` en remplaçant les fichiers de l'application.
3. Ne pas supprimer ni recréer la base de données. Conserver `config/config.php` et les identifiants API existants.
4. Ouvrir `http://localhost/routeur/` et utiliser le menu « Configuration automatique ».
5. Sélectionner le routeur, lancer l'analyse, examiner les alertes, puis confirmer séparément la sauvegarde.

La V1.2 n'exige aucune migration SQL et n'efface aucune table.

## Prérequis

- PHP 7.4 ou plus récent ; extensions PDO MySQL, OpenSSL et sockets.
- MariaDB/MySQL et Apache via XAMPP.
- API RouterOS activée et accessible depuis le PC (TCP 8728 ou API TLS 8729).
- Compte API avec droits de lecture et d'écriture pour la sauvegarde.

## Test effectué sur le paquet

Contrôle de syntaxe PHP sur les fichiers modifiés et contrôle syntaxique JavaScript. Aucun test de connexion réel au MikroTik n'a été effectué lors de la fabrication de cette archive. La sauvegarde devra être testée depuis ton installation.


## V1.3 — Diagnostic Device Mode et prérequis Hotspot
- L'assistant lit maintenant `/system/device-mode/print` et signale explicitement `hotspot=no` ou `flagged=yes`.
- Si le Device Mode bloque Hotspot, l'interface explique la validation physique requise et affiche la commande ciblée `/system/device-mode/update hotspot=yes`.
- L'assistant ne change pas le Device Mode à distance et ne remplace pas le mode global.
- La détection DHCP écarte les serveurs désactivés, invalides ou signalés non actifs ; la route par défaut n'est considérée active que si RouterOS la signale active.
- Les valeurs Device Mode `no/false/0` sont normalisées ; les modes `home` et `basic` sont traités comme bloquants pour Hotspot si aucun override ne l’autorise.
- Correction de la génération du nom de sauvegarde (identité du routeur initialisée avant utilisation).
- Aucun SQL ni changement de base de données.
