<?php

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Mvc\Model\Migration;

/**
 * The file of a partitioned table from generate before #443: no indexes, no column comments and no
 * options
 */
return new class extends Migration {
    public function morph(): void
    {
        $this->morphTable('issue_443_old', [
            'columns'    => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
                new Column('code', ['type' => Column::TYPE_INTEGER]),
            ],
            'indexes'    => [],
            'references' => [],
        ]);
    }
};
