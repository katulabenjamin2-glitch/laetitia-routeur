Base : laetitia_mikrotik_manager
Le script install.sql crée la base et les tables avec IF NOT EXISTS.
Aucune suppression de la base historique microtic.
L'installateur ajoute aussi de façon additive les colonnes de migration requises si une base V0.2 existe déjà.
