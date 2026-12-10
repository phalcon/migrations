<?php

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Mvc\Model\Migration;

/**
 * The foreign key refers to a table that does not exist: the version stops after the attaches
 */
return new class extends Migration {
    public function morph(): void
    {
        $this->morphTable('issue_443_fk_items', [
            'columns'    => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('order_id', ['type' => Column::TYPE_INTEGER]),
            ],
            'references' => [
                new Reference('fk_issue_443_fk_items_missing', [
                    'referencedTable'   => 'issue_443_missing',
                    'columns'           => ['order_id'],
                    'referencedColumns' => ['id'],
                ]),
            ],
        ]);
    }
};
