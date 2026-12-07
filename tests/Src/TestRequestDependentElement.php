<?php

namespace DNADesign\Elemental\Tests\Src;

use DNADesign\Elemental\Models\BaseElement;
use SilverStripe\CMS\Controllers\ContentController;
use SilverStripe\Control\Controller;
use SilverStripe\Dev\TestOnly;

class TestRequestDependentElement extends BaseElement implements TestOnly
{
    private static $table_name = 'TestRequestDependentElement';

    /**
     * Reads the current controller's session, page and request URL, as a block rendering a form does
     */
    public function getRequestContent(): string
    {
        $controller = Controller::curr();
        $controller->getRequest()->getSession(); // Throws when there is no session
        $pageTitle = $controller instanceof ContentController ? $controller->data()->Title : 'no page';
        return 'Rendered on ' . $pageTitle . ' at [' . $controller->getRequest()->getURL() . ']';
    }
}
