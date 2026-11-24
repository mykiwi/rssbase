---
paths:
  - "app/src/Entity/**"
  - "app/src/Migrations/**"
---

# Doctrine entities

- The primary key column of an entity is named after its table: `<table>_id`, as `account_id` for `account`. The property
  stays `$id`, and the column attribute gives the name: `#[ORM\Column(name: 'account_id')]`.
- The primary key is an auto-increment integer, unless an id leaves the application (URL, API, message created before
  the insert): then a UUIDv7.
- A relation names both columns: `#[ORM\JoinColumn(name: 'account_id', referencedColumnName: 'account_id')]`. Doctrine
  defaults the referenced column to `id` (`NamingStrategy::referenceColumnName()` does not know the target class), so a
  naming strategy cannot apply this rule.
- The tables that a package owns keep the columns of the package: `messenger_messages`, `processed_messages`,
  `doctrine_migration_versions`.
