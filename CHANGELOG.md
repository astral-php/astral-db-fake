# Changelog

## 0.3.0 — 2026-12-30

- Option `--edge-cases`.
- Avertissement pour les déclencheurs.
- E-mails jamais tronqués hors du domaine `.test`.
- Petits entiers, `DATE`, `TIME` et `YEAR` respectés.

## 0.2.0 — 2026-12-30

- MySQL : lecture du schéma (dont `ENUM`, `DECIMAL`, `JSON`), tables InnoDB exigées.
- Mêmes valeurs quel que soit l'ordre des colonnes.
- Les motifs de remboursement, de refus et d'annulation restent vides.

## 0.1.0 — 2026-12-28

- Commandes `db:fake:inspect` et `db:fake` : comptes inventés dans une table `users` vide (SQLite).
- Toutes les tables vides : relations, unicité, recette `config/db-fake.json`, `--seed`, `--table`.
- Compatible avec `astral-core` 2.1.
