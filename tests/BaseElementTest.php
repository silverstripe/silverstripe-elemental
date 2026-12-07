<?php

namespace DNADesign\Elemental\Tests;

use DNADesign\Elemental\Controllers\ElementController;
use DNADesign\Elemental\Extensions\ElementalPageExtension;
use DNADesign\Elemental\Models\BaseElement;
use DNADesign\Elemental\Models\ElementalArea;
use DNADesign\Elemental\Models\ElementContent;
use DNADesign\Elemental\Tests\Src\TestContentForSearchIndexExtension;
use DNADesign\Elemental\Tests\Src\TestDataObject;
use DNADesign\Elemental\Tests\Src\TestElement;
use DNADesign\Elemental\Tests\Src\TestElementDataObject;
use DNADesign\Elemental\Tests\Src\TestDataObjectWithCMSEditLink;
use DNADesign\Elemental\Tests\Src\TestMultipleHtmlFieldsElement;
use DNADesign\Elemental\Tests\Src\TestPage;
use DNADesign\Elemental\Tests\Src\TestPreviewableDataObjectWithLink;
use DNADesign\Elemental\Tests\Src\TestRequestDependentElement;
use InvalidArgumentException;
use Page;
use ReflectionClass;
use SilverStripe\Control\Controller;
use SilverStripe\Control\Director;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\FunctionalTest;
use SilverStripe\Forms\FieldList;
use SilverStripe\VersionedAdmin\Forms\HistoryViewerField;
use PHPUnit\Framework\Attributes\DataProvider;

class BaseElementTest extends FunctionalTest
{
    protected static $fixture_file = [
        'ElementalPageExtensionTest.yml',
        'ElementalAreaDataObjectTest.yml'
    ];

    protected static $required_extensions = [
        Page::class => [
            ElementalPageExtension::class,
        ],
        TestDataObject::class => [
            ElementalPageExtension::class,
        ],
        TestDataObjectWithCMSEditLink::class => [
            ElementalPageExtension::class,
        ],
    ];

    protected static $extra_dataobjects = [
        TestPage::class,
        TestElement::class,
        TestDataObject::class,
        TestDataObjectWithCMSEditLink::class,
        TestElementDataObject::class,
        TestMultipleHtmlFieldsElement::class,
        TestPreviewableDataObjectWithLink::class,
        TestRequestDependentElement::class,
    ];

    public function testSimpleClassName()
    {
        $element = $this->objFromFixture(ElementContent::class, 'content1');

        $this->assertEquals('dnadesign__elemental__models__elementcontent', $element->getSimpleClassName());
    }

    /**
     * Test to ensure backwards compatibility with old Anchor IDs.
     */
    public function testDisablePrettyAnchor()
    {
        Config::modify()->set(BaseElement::class, 'disable_pretty_anchor_name', true);

        $area = ElementalArea::create();
        $area->Elements()->add(BaseElement::create(array('Title' => 'Element 1', 'Sort' => 1)));
        $area->Elements()->add(BaseElement::create(array('Title' => 'Element 1', 'Sort' => 2)));
        $area->Elements()->add(BaseElement::create(array('Title' => 'Element 1', 'Sort' => 3)));
        $area->Elements()->add(BaseElement::create(array('Title' => 'Element 1', 'Sort' => 4)));
        $area->write();

        $recordSet = $area->Elements()->toArray();
        $this->assertEquals('e'.$recordSet[0]->ID, $recordSet[0]->getAnchor());
        $this->assertEquals('e'.$recordSet[1]->ID, $recordSet[1]->getAnchor());
        $this->assertEquals('e'.$recordSet[2]->ID, $recordSet[2]->getAnchor());
        $this->assertEquals('e'.$recordSet[3]->ID, $recordSet[3]->getAnchor());
    }

    /**
     * Test the stop-clashing logic if two BaseElement classes have the same $Title.
     */
    public function testSameTitle()
    {
        Config::modify()->set(BaseElement::class, 'enable_title_in_template', true);

        $area = ElementalArea::create();
        $area->Elements()->add(BaseElement::create(array('Title' => 'Element 1', 'Sort' => 1)));
        $area->Elements()->add(BaseElement::create(array('Title' => 'Element 1', 'Sort' => 2)));
        $area->Elements()->add(BaseElement::create(array('Title' => 'Element 1', 'Sort' => 3)));
        $area->Elements()->add(BaseElement::create(array('Title' => 'Element 1', 'Sort' => 4)));
        $area->write();

        $recordSet = $area->Elements()->toArray();
        foreach ($recordSet as $record) {
            // NOTE: This puts it into the $_anchor protected variable
            //       and caches it.
            $record->getAnchor();
        }
        $this->assertEquals('element-1', $recordSet[0]->getAnchor());
        $this->assertEquals('element-1-2', $recordSet[1]->getAnchor());
        $this->assertEquals('element-1-3', $recordSet[2]->getAnchor());
        $this->assertEquals('element-1-4', $recordSet[3]->getAnchor());
    }

    public function testGetCmsFields()
    {
        $element = $this->objFromFixture(ElementContent::class, 'content1');

        $this->assertInstanceOf(FieldList::class, $element->getCMSFields());
    }

    public function testGetController()
    {
        $element = $this->objFromFixture(ElementContent::class, 'content1');
        $controller = $element->getController();

        $this->assertInstanceOf(ElementController::class, $controller);

        $this->assertEquals($element, $controller->getElement(), 'Controller has element');
        $this->assertEquals('Test Content', $controller->Title, 'Controller fallbacks to element');
    }

    public function testLink()
    {
        $element = $this->objFromFixture(ElementContent::class, 'content1');

        $this->assertStringContainsString($element->getPage()->Link(), $element->Link());
    }

    public function testGetEditLink()
    {
        Director::config()->set('alternate_base_url', 'http://example.com');

        /** @var ElementContent $element */
        $element = $this->objFromFixture(ElementContent::class, 'content1');
        $editLink = $element->getEditLink();

        $this->assertStringContainsString('http://example.com', $editLink, 'Link should be absolute');
        $this->assertStringContainsString('pages/edit', $editLink, 'Link should contain reference to the page');
    }

    public function testGetIcon()
    {
        $element = new ElementContent();
        $this->assertStringContainsString('class="font-icon-block-content"', $element->getIcon());

        Config::modify()->set(ElementContent::class, 'icon', '');
        $this->assertEmpty($element->getIcon());
    }

    public function testNoHistoryForUnsavedElements()
    {
        $newElement = new ElementContent();
        $newElementHistory = $newElement->getCMSFields()->dataFieldByName('ElementHistory');
        $this->assertNull($newElementHistory, 'Unsaved elements should not have history yet');
    }

    public function testGetHistoryViewerField()
    {
        $this->logInWithPermission();

        /** @var ElementContent $element */
        $element = $this->objFromFixture(ElementContent::class, 'content1');

        $history = $element->getCMSFields()->dataFieldByName('ElementHistory');
        $this->assertInstanceOf(HistoryViewerField::class, $history, 'History should be added');
    }

    public function testStyleVariants()
    {
        $styles = [
            'option1' => 'Option 1',
            'option2' => 'Option 2'
        ];

        Config::modify()->set(ElementContent::class, 'styles', $styles);
        $element = $this->objFromFixture(ElementContent::class, 'content1');

        $this->assertEquals($styles, $element->getCMSFields()->dataFieldByName('Style')->getSource());

        $element->Style = 'option1';
        $this->assertEquals('option1', $element->getStyleVariant());

        // set a outdated style, should not add.
        $element->Style = 'old';
        $this->assertEquals('', $element->getStyleVariant());
    }

    public function testFirst()
    {
        $element = $this->objFromFixture(ElementContent::class, 'content1');
        $element2 = $this->objFromFixture(ElementContent::class, 'content2');

        $this->assertTrue($element->First());
        $this->assertFalse($element2->First());
    }

    public function testLast()
    {
        $element = $this->objFromFixture(ElementContent::class, 'content1');
        $element2 = $this->objFromFixture(ElementContent::class, 'content2');

        $this->assertFalse($element->Last());
        $this->assertTrue($element2->Last());
    }

    public function testTotalItems()
    {
        $element = $this->objFromFixture(ElementContent::class, 'content1');
        $element3 = $this->objFromFixture(ElementContent::class, 'content3');

        $this->assertEquals(2, $element->TotalItems());
        $this->assertEquals(1, $element3->TotalItems());
    }

    public function testEvenOdd()
    {
        $element = $this->objFromFixture(ElementContent::class, 'content1');
        $element2 = $this->objFromFixture(ElementContent::class, 'content2');
        $element3 = $this->objFromFixture(ElementContent::class, 'content3');

        $this->assertEquals('odd', $element->EvenOdd());
        $this->assertEquals('even', $element2->EvenOdd());
        $this->assertEquals('odd', $element3->EvenOdd());
    }

    public function testOnBeforeWrite()
    {
        /** @var ElementalArea $area */
        $area = $this->objFromFixture(ElementalArea::class, 'area51');

        $element1 = new ElementContent();
        $element1->ParentID = $area->ID;
        $element1->write();
        $baselineSort = $element1->Sort;

        $element2 = new ElementContent();
        $element2->ParentID = $area->ID;
        $element2->write();
        $this->assertEquals($baselineSort + 1, $element2->Sort, 'Sort order should be higher than the max');

        // Use a different element type, ensuring that sort orders are relative to the BaseElement
        $element3 = new TestElement();
        $element3->ParentID = $area->ID;
        $element3->write();
        $this->assertEquals($baselineSort + 2, $element3->Sort, 'Sort order should be higher than the max');
    }

    public function testOnBeforeWriteNoParent()
    {
        $element1 = new ElementContent();
        $element1->write();

        $this->assertEquals(0, (int) $element1->Sort);
    }

    public function testGetContentForSearchIndex()
    {
        $element = $this->objFromFixture(ElementContent::class, 'content4');
        // Content should have tags stripped with a space before what were the < characters
        // One closing tag plus one opening tag means there should be two spaced between paragraphs
        $this->assertEquals('One paragraph  And another one', $element->getContentForSearchIndex());
    }

    public function testUpdateContentForSearchIndex()
    {
        ElementContent::add_extension(TestContentForSearchIndexExtension::class);
        $element = $this->objFromFixture(ElementContent::class, 'content4');
        // Content should be updated by the extension
        $this->assertEquals('This is the updated content.', $element->getContentForSearchIndex());
        ElementContent::remove_extension(TestContentForSearchIndexExtension::class);
    }

    public function testGetContentForSearchIndexWithoutController()
    {
        $element = $this->createRequestDependentElementOnPage('Indexed page');

        $this->assertSame(
            'Rendered on Indexed page at [indexed-page]',
            $this->getContentForSearchIndexWithoutController($element)
        );
    }

    public function testGetContentForSearchIndexWithoutControllerOnNestedPage()
    {
        $parent = TestPage::create(['Title' => 'Parent page']);
        $parent->write();
        $element = $this->createRequestDependentElementOnPage('Child page', $parent->ID);

        $this->assertSame(
            'Rendered on Child page at [parent-page/child-page]',
            $this->getContentForSearchIndexWithoutController($element)
        );
    }

    public function testGetContentForSearchIndexWithoutControllerOrPage()
    {
        $element = TestRequestDependentElement::create();
        $element->write();

        $this->assertSame('Rendered on no page at []', $this->getContentForSearchIndexWithoutController($element));
    }

    /**
     * Creates a request-dependent element on a new page
     */
    private function createRequestDependentElementOnPage(string $title, int $parentID = 0): TestRequestDependentElement
    {
        $area = ElementalArea::create();
        $area->write();
        $page = TestPage::create([
            'Title' => $title,
            'ParentID' => $parentID,
            'ElementalAreaID' => $area->ID,
        ]);
        $page->write();
        $element = TestRequestDependentElement::create(['ParentID' => $area->ID]);
        $element->write();
        return $element;
    }

    /**
     * Gets the element's search content with the test's controllers removed,
     * and checks that no controller is left behind
     */
    private function getContentForSearchIndexWithoutController(BaseElement $element): string
    {
        $controllers = [];
        while ($controller = Controller::curr()) {
            $controllers[] = $controller;
            $controller->popCurrent();
        }

        try {
            $content = $element->getContentForSearchIndex();
            $this->assertNull(Controller::curr());
            return $content;
        } finally {
            foreach (array_reverse($controllers) as $controller) {
                $controller->pushCurrent();
            }
        }
    }

    public static function getElementAnchorDataProvider(): array
    {
        return [
            [
                TestMultipleHtmlFieldsElement::class,
                'multiHtmlFields1',
                [
                    'anchor1',
                    'anchor2',
                    'anchor3',
                    'anchor4',
                ]
            ],
            [
                TestMultipleHtmlFieldsElement::class,
                'multiHtmlFields2',
                []
            ],
        ];
    }

    #[DataProvider('getElementAnchorDataProvider')]
    public function testGetAnchorsInContent(string $elementClass, string $elementName, array $expectedAnchors): void
    {
        $element = $this->objFromFixture($elementClass, $elementName);
        array_unshift($expectedAnchors, $element->getAnchor());
        // We use array values here because `array_unique` in `getAnchorsInContent()` doesn't reset array indices
        $this->assertSame($expectedAnchors, array_values($element->getAnchorsInContent()));
    }

    public static function getElementCMSLinkDataProvider()
    {
        return [
            // Regular DataObject as parent
            'DataObject using $directLink' => [
                TestElement::class,
                'elementDataObject1',
                '@admin/[0-9]+/ItemEditForm/field/ElementalArea/item/[0-9]+/edit/?$@',
                true
            ],
            'DataObject not inline editable' => [
                TestElementDataObject::class,
                'testElementDataObject1',
                '@admin/[0-9]+/ItemEditForm/field/ElementalArea/item/[0-9]+/edit/?$@',
            ],
            'DataObject is inline editable' => [
                ElementContent::class,
                'contentDataObject1',
                '@admin/[0-9]+/?$@',
            ],
            // SiteTree subclass as parent
            'Page using $directLink' => [
                ElementContent::class,
                'content1',
                '@admin/pages/edit/EditForm/[0-9]+/field/ElementalArea/item/[0-9]+/edit/?$@',
                true
            ],
            'page not inline editable' => [
                TestElementDataObject::class,
                'testElementDataObject2',
                '@admin/pages/edit/EditForm/[0-9]+/field/ElementalArea/item/[0-9]+/edit/?$@',
            ],
            'Page is inline editable' => [
                ElementContent::class,
                'content1',
                '@admin/pages/edit/show/[0-9]+/?$@',
            ],
            // DataObject without getCMSEditLink method implemented
            'No getCMSEditLink method (inline editable)' => [
                TestElement::class,
                'elementDataObject2',
                null
            ],
            'Not getCMSEditLink method (using directLink)' => [
                TestElement::class,
                'elementDataObject2',
                null,
                true
            ],
        ];
    }

    #[DataProvider('getElementCMSLinkDataProvider')]
    public function testGetCMSEditLink(string $class, string $element, ?string $link, bool $directLink = false)
    {
        $object = $this->objFromFixture($class, $element);
        $editLink = $object->getCMSEditLink($directLink);

        if ($link) {
            $this->assertMatchesRegularExpression($link, $editLink);
        } else {
            $this->assertNull($editLink);
        }
    }

    public static function canDeleteProvider()
    {
        return [
            // Element on Page
            'element1' => [
                ElementContent::class,
                'content1',
                'ADMIN',
            ],
            // Element in DataObject
            'element2' => [
                TestElement::class,
                'elementDataObject1',
                'CMS_ACCESS_CMSMain',
            ],
        ];
    }

    #[DataProvider('canDeleteProvider')]
    public function testCanDelete(
        string $class,
        string $element,
        string $permission
    ) {
        $this->logOut();
        $this->logInWithPermission($permission);
        $object = $this->objFromFixture($class, $element);
        $canDelete = $object->canDelete();
        $this->assertNotNull($canDelete);
        $this->assertTrue($canDelete);
    }

    public static function linksProvider()
    {
        return [
            // Element on Page
            'element1' => [
                ElementContent::class,
                'content1',
                '/test-elemental#e1',
            ],
            // Element in DataObject
            'element2' => [
                TestElement::class,
                'elementDataObject1',
                null,
            ],
        ];
    }

    #[DataProvider('linksProvider')]
    public function testLinkWithDataObject(string $class, string $element, ?string $link)
    {
        $object = $this->objFromFixture($class, $element);
        $this->assertEquals($link, $object->Link());
    }

    #[DataProvider('linksProvider')]
    public function testAbsoluteLink(string $class, string $element, ?string $link)
    {
        $link = $link ? Director::absoluteURL($link) : $link;
        $object = $this->objFromFixture($class, $element);
        $absoluteLink = $object->AbsoluteLink();
        $this->assertEquals($link, $absoluteLink);
    }

    public static function previewLinksProvider()
    {
        return [
            // Element on Page
            [
                ElementContent::class,
                'content1',
                '/test-elemental',
            ],
            // Element in DataObject WITHOUT PreviewLink or Link
            [
                TestElement::class,
                'elementDataObject2',
                null,
            ],
            // Element in DataObject WITH PreviewLink WITHOUT Link
            [
                TestElement::class,
                'elementDataObject3',
                'preview-link',
            ],
            // Element in DataObject WITH PreviewLink AND Link (different paths)
            [
                TestElement::class,
                'elementDataObject4',
                'base-link',
            ],
            // Element in DataObject WITH PreviewLink AND Link which has its own query string and anchor link
            [
                TestElement::class,
                'elementDataObject5',
                'base-link?something=value&somethingelse=value2',
            ],
        ];
    }

    #[DataProvider('previewLinksProvider')]
    public function testPreviewLink(string $class, string $elementIdentifier, ?string $link)
    {
        /** @var BaseElement $element */
        $element = $this->objFromFixture($class, $elementIdentifier);
        $previewLink = $element->PreviewLink() ?? '';
        // Remove SubsiteID from preview link in case subsites is installed
        $rx = '/[?|&]SubsiteID=[0-9]+/';
        if (preg_match($rx, $previewLink)) {
            $previewLink = preg_replace($rx, '', $previewLink);
        }

        if ($link) {
            // Note that the preview link is suffixed with forward slash when subsites is installed
            // because of BaseElementSubsites::updatePreviewLink() use of HTTP::setGetVar()
            // which turns relative urls to absolute urls
            $regex = '/^\/?' . preg_quote($link, '/') . '[?&]' . preg_quote('ElementalPreview=', '/')
                .'\d*#' . $element->getAnchor() . '$/';
            $this->assertMatchesRegularExpression($regex, $previewLink);
            // Doesn't try to blindly append query string and anchor - but instead merges intelligently with
            // whatever's already there
            $this->assertSame(1, substr_count($previewLink, '?'));
            $this->assertSame(1, substr_count($previewLink, '#'));
        } else {
            $this->assertEmpty(rtrim($previewLink ?? '', '/'));
        }
    }

    public function testGetContentForCmsSearch()
    {
        $element = $this->objFromFixture(ElementContent::class, 'content1');
        $this->assertSame('Test Content', $element->getContentForCmsSearch());
        $element = $this->objFromFixture(TestElement::class, 'elementDataObject3');
        $this->assertSame('Hello Test|#|Element 3', $element->getContentForCmsSearch());
    }

    public function testGetPage()
    {
        $element = $this->objFromFixture(ElementContent::class, 'content1');

        $this->assertStringContainsString($element->getPage()->Title, 'Test Elemental');

        $newArea = $this->objFromFixture(ElementalArea::class, 'area52');
        $element->ParentID = $newArea->ID;

        $this->assertStringContainsString($element->getPage()->Title, 'Page with one elements');
    }

    public function testMoveToNotStored(): void
    {
        $element = new BaseElement();
        $element->write();
        $element->publishSingle();
        $parent = new ElementalArea();
        $this->expectException(InvalidArgumentException::class);
        $element->moveTo($parent);
    }

    public function testMoveToSameParent(): void
    {
        $parent = new ElementalArea();
        $parentID = $parent->write();
        $element = new BaseElement(['ParentID' => $parentID]);
        $element->write();
        $element->publishSingle();
        $this->expectException(InvalidArgumentException::class);
        $element->moveTo($parent);
    }

    public function testMoveToInvalidParent(): void
    {
        $parent = $this->objFromFixture(ElementalArea::class, 'areaDataObject1');
        $element = new BaseElement(['ParentID' => 999999]);
        $element->write();
        $element->publishSingle();
        TestDataObjectWithCMSEditLink::config()->set('disallowed_elements', [BaseElement::class]);
        $this->expectException(InvalidArgumentException::class);
        $element->moveTo($parent);
    }

    public function testMoveToValidParent(): void
    {
        $parent = $this->objFromFixture(ElementalArea::class, 'areaDataObject1');
        $element = new BaseElement(['sort' => 56]);
        $element->write();
        $element->publishSingle();

        $this->expectException(InvalidArgumentException::class);
        $element->moveTo($parent);

        $this->assertSame(1, $element->Sort);
        $this->assertFalse($element->isPublished());
        $this->assertSame($parent->ID, $element->ParentID);
    }
}
