# CakePHP Mongo Plugin

- [ODM Documentation](ODM/)
  - [Database Basics](ODM/database-basics.md)
  - [Collection Objects](ODM/collections.md)
  - [Documents](ODM/documents.md)
  - [Schema System](ODM/schema-system.md)
  - [Query Builder](ODM/query-builder.md)
  - [Retrieving Data & Result Sets](ODM/retrieving-data-and-resultsets.md)
  - [Saving Data](ODM/saving-data.md)
  - [Deleting Data](ODM/deleting-data.md)
  - [Validating Data](ODM/validation.md)
  - [Behaviors](ODM/behaviors.md)
    - [CounterCache](ODM/behaviors/counter-cache.md)
    - [SoftDelete](ODM/behaviors/soft-delete.md)
    - [Timestamp](ODM/behaviors/timestamp.md)
    - [Translate](ODM/behaviors/translate.md)
    - [Tree](ODM/behaviors/tree.md)
  - [Associations - Linking Collections Together](ODM/associations.md)
  - [ORM — Mongo Association Bridge](ODM/orm-mongo-association-bridge.md)
  - [Bake Console](ODM/bake/index.md)
    - [Code Generation with Bake](ODM/bake/usage.md)
    - [Extending Bake](ODM/bake/development.md)
  - [Migrations](ODM/migrations/index.md)
    - [Installation and Overview](ODM/migrations/getting-started/installation-and-overview.md)
    - [Creating Migrations](ODM/migrations/getting-started/creating-migrations.md)
    - [Running and Managing Migrations](ODM/migrations/getting-started/running-and-managing-migrations.md)
    - [Snapshots and Diffs](ODM/migrations/getting-started/snapshots-and-diffs.md)
- [Mongo Cache Engine](cache.md)
- [Mongo Lock Engine](locks.md)
- [Mongo Session Handler](sessions.md)

<a name="introduction"></a>
## Introduction

CakePHP Mongo is a MongoDB ODM with direct ORM parity. Collections correspond to tables and documents to entities, with the same find, save and delete flow, validation, rules, behaviors, events and containable associations. ORM knowledge transfers without relearning, and MongoDB code follows the same conventions, locators and Bake workflows as SQL code.

Documents support nesting under a typed schema. Field types, indexes and JSON schema validators are defined through migrations, and validation runs against that schema. Alongside the classic hasOne, hasMany, belongsTo and belongsToMany, the ODM adds embedOne and embedMany for data stored inside the parent document, plus DBRef references. Queries compile to find and aggregation pipelines, with lookup based eager loading, full text, geospatial and vector search, JSON schema validation, versioned migrations, and transactions.

Mixed SQL and MongoDB applications are supported through an ORM to ODM association bridge. Tables and collections link across the boundary with contain loading, cascade delete and controlled saves. Mongo backed cache, lock and session engines are included, with standalone, replica set and Atlas deployments covered.

<a name="installation"></a>
## Installation

```
composer require crustum/cakephp-mongo-odm
bin/cake plugin load Crustum/Mongo
```
