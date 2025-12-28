<?php

interface iDBhandler {
    public function put(int $mode, string $tbl, $cols, $vals, $opt=null): int;
    public function get(int $mode, string $tbl, $cols, $opt=null);
    public function rem(int $id, string $tbl): bool;
}
