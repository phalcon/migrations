<?php

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Mvc\Model\Migration;

return new class extends Migration {
    public function morph(): void
    {
        $this->morphTable('issue_443_ord_a', [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            ],
            'options' => [
                'PARTITION_BY'    => 'RANGE (id)',
                'PARTITION_OF'    => 'issue_443_ord_z',
                'PARTITION_BOUND' => 'FOR VALUES FROM (0) TO (100)',
            ],
        ]);
    }

    public function up(): void
    {
        echo 'up of issue_443_ord_a;';
    }
};
