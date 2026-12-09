<?php

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Mvc\Model\Migration;

return new class extends Migration {
    public function morph(): void
    {
        $this->morphTable('issue_437_child', [
            'columns'    => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
                new Column('parent_id', ['type' => Column::TYPE_INTEGER]),
            ],
            'indexes'    => [
                new Index('PRIMARY', ['id'], 'PRIMARY'),
            ],
            'references' => [
                new Reference('fk_issue_437_child_parent_id', [
                    'referencedTable'   => 'issue_437_parent',
                    'columns'           => ['parent_id'],
                    'referencedColumns' => ['id'],
                ]),
            ],
        ]);
    }
};
