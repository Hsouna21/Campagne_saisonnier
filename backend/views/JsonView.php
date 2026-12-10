<?php
declare(strict_types=1);

final class JsonView
{
    public static function render(array $data,int $status=200): never
    {
        http_response_code($status);
        echo json_encode($data,JSON_UNESCAPED_UNICODE);
        exit;
    }
}
