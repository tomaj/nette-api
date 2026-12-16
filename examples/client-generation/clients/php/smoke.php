<?php

declare(strict_types=1);

// the spec says servers[0].url is https://api.example.com, the smoke test calls the API started by e2e.sh
$host = getenv('API_URL') ?: 'http://127.0.0.1:8102';

require __DIR__ . '/generated/vendor/autoload.php';

$config = BookshelfClient\Configuration::getDefaultConfiguration()
    ->setHost($host)
    ->setAccessToken('secret-token');
$api = new BookshelfClient\Api\BooksApi(new GuzzleHttp\Client(), $config);

$list = $api->apiV1BooksGet('1980');
$books = $list->getBooks();
if (count($books) !== 1 || $books[0]->getTitle() !== 'Neuromancer') {
    fwrite(STDERR, "fail: GET /api/v1/books returned something else\n");
    exit(1);
}
echo "ok: php client lists the books published since 1980: {$books[0]->getTitle()}\n";

$book = new BookshelfClient\Model\ApiV1BooksPostRequest(['title' => 'Foundation', 'year' => 1951]);
[$created, $status] = $api->apiV1BooksPostWithHttpInfo($book);
if ($status !== 201) {
    fwrite(STDERR, "fail: POST /api/v1/books answered $status\n");
    exit(1);
}
echo "ok: php client adds a book with the bearer token, status $status\n";
