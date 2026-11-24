# Modelo Laravel base

## users

Campos Lab 05: `name`, `email`, `password`, timestamps.
Adicionar pela migration nova:
`nickname`, `role(player|admin)`, `blocked`, `rank`, `deleted_at`.

## games

Campos Lab 05:
`player1_id`, `player2_id`, `winner_id`, `type`, `status`, `began_at`,
`ended_at`, `total_time`, `player1_moves`, `player2_moves`.

O Lab 05 usa enums letter-coded:

- type: `C`, `R`, `B`, `T`
- status: `PE`, `PL`, `E`, `I`

Checkers acrescenta:
`uuid`, `end_reason`, `entry_fee`, `prize`, `player1_rank_before`,
`player1_rank_after`, `player2_rank_before`, `player2_rank_after`, `moves`,
`is_public`, `tournament_match_id`.
