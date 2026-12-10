<?php

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Mvc\Model\Migration;

return new class extends Migration {
    public function morph(): void
    {
        $this->morphTable('issue_443_ord_b', [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            ],
            'options' => [
                'PARTITION_OF'    => 'issue_443_ord_y',
                'PARTITION_BOUND' => 'FOR VALUES FROM (100) TO (150)',
            ],
        ]);
    }

    public function up(): void
    {
        echo 'up of issue_443_ord_b;';
    }
};
