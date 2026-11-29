# CakePHP Mongo Plugin

CakePHP Mongo is a MongoDB ODM with direct ORM parity. Collections correspond to tables and documents to entities, with the same find, save and delete flow, validation, rules, behaviors, events and containable associations. ORM knowledge transfers without relearning, and MongoDB code follows the same conventions, locators and Bake workflows as SQL code.

Documents support nesting under a typed schema. Field types, indexes and JSON schema validators are defined through migrations, and validation runs against that schema. Alongside the classic hasOne, hasMany, belongsTo and belongsToMany, the ODM adds embedOne and embedMany for data stored inside the parent document, plus DBRef references. Queries compile to find and aggregation pipelines, with lookup based eager loading, full text, geospatial and vector search, JSON schema validation, versioned migrations, and transactions.

Mixed SQL and MongoDB applications are supported through an ORM to ODM association bridge. Tables and collections link across the boundary with contain loading, cascade delete and controlled saves. Mongo backed cache, lock and session engines are included, with standalone, replica set and Atlas deployments covered.

## Requirements

* PHP 8.4+

See [Versions.md](docs/Versions.md) for the supported CakePHP versions.

## Installation

Installation into a CakePHP application is done with [composer](https://getcomposer.org):

```
composer require crustum/cakephp-mongo-odm
```

Load the plugin:

```
bin/cake plugin load Crustum/Mongo
```

## Documentation

For documentation, as well as tutorials, see the [docs](docs/index.md) directory of this repository.

## License

Licensed under the [MIT](http://www.opensource.org/licenses/mit-license.php) License. Redistributions of the source code included in this repository must retain the copyright notice found in each file.
