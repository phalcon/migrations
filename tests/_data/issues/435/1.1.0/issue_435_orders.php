<?php

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Mvc\Model\Migration;

return new class extends Migration {
    public function morph(): void
    {
        $this->morphTable('issue_435_orders', [
            'columns'    => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
                new Column('user_code', ['type' => Column::TYPE_INTEGER]),
            ],
            'indexes'    => [
                new Index('PRIMARY', ['id'], 'PRIMARY'),
            ],
            'references' => [
                new Reference('fk_issue_435_orders_user_code', [
                    'referencedTable'   => 'issue_435_users',
                    'columns'           => ['user_code'],
                    'referencedColumns' => ['code'],
                ]),
            ],
        ]);
    }
};
