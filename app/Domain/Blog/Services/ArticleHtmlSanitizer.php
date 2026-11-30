<?php

declare(strict_types=1);

namespace App\Domain\Blog\Services;

use App\Domain\Blog\Services\Sanitizer\AllowedClassAttributeSanitizer;
use App\Domain\Blog\Services\Sanitizer\OembedUrlAttributeSanitizer;
use App\Domain\Blog\Services\Sanitizer\SafeLinkAttributeSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

final class ArticleHtmlSanitizer
{
    private const int MAX_INPUT_LENGTH_BYTES = 500_000;

    private readonly HtmlSanitizer $sanitizer;

    public function __construct()
    {
        $config = (new HtmlSanitizerConfig)
            ->defaultAction(HtmlSanitizerAction::Drop)
            ->withMaxInputLength(self::MAX_INPUT_LENGTH_BYTES)
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->allowRelativeLinks(true)
            ->allowMediaSchemes(['http', 'https'])
            ->allowRelativeMedias(true)
            ->blockElement('h1')
            ->dropElement('script')
            ->dropElement('style')
            ->dropElement('iframe')
            ->dropElement('frame')
            ->dropElement('frameset')
            ->dropElement('object')
            ->dropElement('embed')
            ->dropElement('applet')
            ->dropElement('svg')
            ->dropElement('math')
            ->dropElement('form')
            ->dropElement('input')
            ->dropElement('textarea')
            ->dropElement('select')
            ->dropElement('button')
            ->dropElement('noscript')
            ->dropElement('template')
            ->dropElement('meta')
            ->dropElement('link')
            ->dropElement('base')
            ->allowElement('p')
            ->allowElement('br')
            ->allowElement('hr')
            ->allowElement('h2')
            ->allowElement('h3')
            ->allowElement('h4')
            ->allowElement('strong')
            ->allowElement('b')
            ->allowElement('em')
            ->allowElement('i')
            ->allowElement('blockquote')
            ->allowElement('ul')
            ->allowElement('ol')
            ->allowElement('li')
            ->allowElement('pre')
            ->allowElement('code', ['class'])
            ->allowElement('a', ['href', 'title', 'target', 'rel'])
            ->allowElement('figure', ['class'])
            ->allowElement('figcaption')
            ->allowElement('img', ['src', 'alt', 'title', 'width', 'height'])
            ->allowElement('table')
            ->allowElement('thead')
            ->allowElement('tbody')
            ->allowElement('tfoot')
            ->allowElement('tr')
            ->allowElement('th', ['colspan', 'rowspan', 'scope'])
            ->allowElement('td', ['colspan', 'rowspan', 'scope'])
            ->allowElement('caption')
            ->allowElement('colgroup')
            ->allowElement('col', ['span'])
            ->allowElement('oembed', ['url'])
            ->withAttributeSanitizer(new AllowedClassAttributeSanitizer)
            ->withAttributeSanitizer(new OembedUrlAttributeSanitizer)
            ->withAttributeSanitizer(new SafeLinkAttributeSanitizer);

        $this->sanitizer = new HtmlSanitizer($config);
    }

    public function sanitize(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        return $this->sanitizer->sanitize($html);
    }
}
