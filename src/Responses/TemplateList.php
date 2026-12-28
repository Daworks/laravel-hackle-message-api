<?php

namespace Daworks\HackleMessage\Responses;

use ArrayIterator;
use Countable;
use IteratorAggregate;
use Traversable;

/** 알림톡 템플릿 목록의 한 페이지. */
class TemplateList extends Response implements Countable, IteratorAggregate
{
    /** @var \Daworks\HackleMessage\Responses\Template[] */
    private readonly array $templates;

    /** 현재 페이지 번호. 0부터 시작한다. */
    public readonly int $page;

    public readonly int $size;

    public readonly int $total;

    public readonly int $totalPages;

    public readonly bool $hasNext;

    public function __construct(array $payload)
    {
        parent::__construct($payload);

        $this->templates = Template::collect($this->get('content'));

        $page = new Response($this->array('page'));

        $this->page = (int) $page->scalar('number');
        $this->size = (int) $page->scalar('size');
        $this->total = (int) $page->scalar('totalElements');
        $this->totalPages = (int) $page->scalar('totalPages');
        $this->hasNext = (bool) $page->scalar('hasNext');
    }

    /** @return \Daworks\HackleMessage\Responses\Template[] */
    public function templates(): array
    {
        return $this->templates;
    }

    /** 현재 페이지의 템플릿 수. */
    public function count(): int
    {
        return count($this->templates);
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->templates);
    }
}
