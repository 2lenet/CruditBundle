<?php

declare(strict_types=1);

namespace phpunit\Unit\Form\Type;

use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\Mapping\ClassMetadata as DoctrineClassMetadata;
use Doctrine\Persistence\ObjectManager;
use Lle\CruditBundle\Form\Type\FileType;
use Metadata\AdvancedMetadataFactoryInterface;
use Metadata\ClassHierarchyMetadata;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormView;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Vich\UploaderBundle\Handler\UploadHandler;
use Vich\UploaderBundle\Injector\FileInjectorInterface;
use Vich\UploaderBundle\Mapping\PropertyMapping;
use Vich\UploaderBundle\Mapping\PropertyMappingFactory;
use Vich\UploaderBundle\Mapping\PropertyMappingResolverInterface;
use Vich\UploaderBundle\Metadata\ClassMetadata;
use Vich\UploaderBundle\Metadata\MetadataReader;
use Vich\UploaderBundle\Storage\StorageInterface;

/**
 * The FileType of Crudit: download_route and image_route generated with the id of the entity that holds the file (a
 * line of a collection: its own; its Doctrine identifier, else its property id), the name cleaned from the stored name
 * of the mapping.
 */
class FileTypeTest extends TypeTestCase
{
    protected function getExtensions(): array
    {
        $reader = $this->createStub(AdvancedMetadataFactoryInterface::class);
        $reader->method('getMetadataForClass')->willReturnCallback(static function (string $class): ClassHierarchyMetadata {
            $metadata = new ClassMetadata($class);
            $metadata->fields = ['file' => ['mapping' => 'documents', 'propertyName' => 'file', 'fileNameProperty' => 'name']];
            $hierarchy = new ClassHierarchyMetadata();
            $hierarchy->addClassMetadata($metadata);

            return $hierarchy;
        });
        $resolver = new class implements PropertyMappingResolverInterface {
            public function resolve(object|array $obj, string $fieldName, array $mappingData): PropertyMapping
            {
                return new PropertyMapping($mappingData['propertyName'], $mappingData['fileNameProperty']);
            }
        };
        $factory = new PropertyMappingFactory(new MetadataReader($reader), $resolver);

        $storage = $this->createStub(StorageInterface::class);
        // A signed url of a storage: never read for the name
        $storage->method('resolveUri')->willReturnCallback(static fn (FileTypeDocument|FileTypeCodedDocument|FileTypeCompositeDocument|FileTypeOwnedDocument $object): ?string => null === $object->name ? null : 'https://bucket.example/' . $object->name . '?X-Amz-Signature=abc');
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static fn (string $route, array $parameters): string => '/' . $route . '/' . $parameters['id']);
        $handler = new UploadHandler($factory, $storage, $this->createStub(FileInjectorInterface::class), $this->createStub(EventDispatcherInterface::class));

        // Doctrine manages the entities with an identifier of their own (code, composite), not FileTypeDocument
        $doctrine = $this->createStub(ManagerRegistry::class);
        $doctrine->method('getManagerForClass')->willReturnCallback(function (string $class): ?ObjectManager {
            if (FileTypeDocument::class === $class) {
                return null;
            }
            $metadata = $this->createStub(DoctrineClassMetadata::class);
            $metadata->method('getIdentifierValues')->willReturnCallback(static fn (object $object): array => match (true) {
                $object instanceof FileTypeCodedDocument => null === $object->code ? [] : ['code' => $object->code],
                $object instanceof FileTypeCompositeDocument => ['order' => $object->order, 'line' => $object->line],
                $object instanceof FileTypeOwnedDocument => ['owner' => $object->owner],
                default => [],
            });
            $manager = $this->createStub(ObjectManager::class);
            $manager->method('getClassMetadata')->willReturn($metadata);

            return $manager;
        });

        return [new PreloadedExtension([new FileType($urls, $storage, $handler, $factory, $doctrine)], [])];
    }

    public function testTheRoutesGetTheIdOfTheEntityOfTheFieldAndTheNameIsCleanedFromTheStoredName(): void
    {
        $view = $this->factory->createBuilder(FormType::class, new FileTypeDocument(12, 'plan-6b05c3e1.pdf'), ['data_class' => FileTypeDocument::class])
            ->add('file', FileType::class, ['download_route' => 'download', 'image_route' => 'thumbnail'])
            ->getForm()
            ->createView();

        self::assertSame('/download/12', $view['file']->vars['download_uri']);
        self::assertSame('/thumbnail/12', $view['file']->vars['image_uri']);
        self::assertSame('plan.pdf', $view['file']->vars['filename'], 'from the stored name, not from the signed url');
    }

    public function testEachLineOfACollectionLinksToItsOwnFile(): void
    {
        $view = $this->factory->createBuilder(FormType::class, ['lines' => [new FileTypeDocument(3, 'front-a1.jpg'), new FileTypeDocument(5, 'back-b2.jpg')]])
            ->add('lines', CollectionType::class, [
                'entry_type' => FileTypeLineType::class,
                'allow_add' => true,
            ])
            ->getForm()
            ->createView();

        self::assertSame('/download/3', $view['lines'][0]['file']->vars['download_uri'], 'not the id of the page');
        self::assertSame('/download/5', $view['lines'][1]['file']->vars['download_uri']);
        self::assertSame('back.jpg', $view['lines'][1]['file']->vars['filename']);
        $prototype = $view['lines']->vars['prototype'];
        self::assertInstanceOf(FormView::class, $prototype);
        self::assertNull($prototype['file']->vars['download_uri'], 'the prototype has no entity');
    }

    public function testWithoutIdNoLinkFromTheRoutes(): void
    {
        $view = $this->factory->createBuilder(FormType::class, new FileTypeDocument(null, null), ['data_class' => FileTypeDocument::class])
            ->add('file', FileType::class, ['download_route' => 'download', 'image_route' => 'thumbnail'])
            ->getForm()
            ->createView();

        self::assertNull($view['file']->vars['download_uri']);
        self::assertArrayNotHasKey('image_uri', $view['file']->vars);
        self::assertArrayNotHasKey('filename', $view['file']->vars);
    }

    public function testTheRoutesGetTheDoctrineIdentifierWhateverItsName(): void
    {
        $view = $this->factory->createBuilder(FormType::class, new FileTypeCodedDocument('AB-12', 'plan-6b05c3e1.pdf'), ['data_class' => FileTypeCodedDocument::class])
            ->add('file', FileType::class, ['download_route' => 'download', 'image_route' => 'thumbnail'])
            ->getForm()
            ->createView();

        self::assertSame('/download/AB-12', $view['file']->vars['download_uri']);
        self::assertSame('/thumbnail/AB-12', $view['file']->vars['image_uri']);
    }

    public function testWithoutIdTheLinkIsNeverTheUriOfTheStorage(): void
    {
        $view = $this->factory->createBuilder(FormType::class, new FileTypeCodedDocument(null, 'plan-6b05c3e1.pdf'), ['data_class' => FileTypeCodedDocument::class])
            ->add('file', FileType::class, ['download_route' => 'download', 'image_route' => 'thumbnail'])
            ->getForm()
            ->createView();

        self::assertNull($view['file']->vars['download_uri'], 'a file stored, but no id: not the public uri of the storage (404 on a private mapping)');
        self::assertArrayNotHasKey('image_uri', $view['file']->vars);
        self::assertSame('plan.pdf', $view['file']->vars['filename']);
    }

    public function testACompositeIdentifierGivesNoLink(): void
    {
        $view = $this->factory->createBuilder(FormType::class, new FileTypeCompositeDocument(7, 2, 'plan-6b05c3e1.pdf'), ['data_class' => FileTypeCompositeDocument::class])
            ->add('file', FileType::class, ['download_route' => 'download'])
            ->getForm()
            ->createView();

        self::assertNull($view['file']->vars['download_uri']);
    }

    public function testAnAssociationAsIdentifierWithoutStringGivesNoLink(): void
    {
        $view = $this->factory->createBuilder(FormType::class, new FileTypeOwnedDocument(new \stdClass(), 'plan-6b05c3e1.pdf'), ['data_class' => FileTypeOwnedDocument::class])
            ->add('file', FileType::class, ['download_route' => 'download'])
            ->getForm()
            ->createView();

        self::assertNull($view['file']->vars['download_uri']);
    }

    public function testWithoutImageRouteThePreviewIsTheUriOfTheStorage(): void
    {
        $view = $this->factory->createBuilder(FormType::class, new FileTypeDocument(12, 'photo.jpg'), ['data_class' => FileTypeDocument::class])
            ->add('file', FileType::class)
            ->getForm()
            ->createView();

        self::assertSame('https://bucket.example/photo.jpg?X-Amz-Signature=abc', $view['file']->vars['image_uri']);
        self::assertSame('photo.jpg', $view['file']->vars['filename'], 'a stored name without unique part is kept');
    }
}

/**
 * An entity with a file of VichUploaderBundle in FileTypeTest.
 */
class FileTypeDocument
{
    public mixed $file = null;

    public function __construct(
        public ?int $id,
        public ?string $name,
    ) {
    }
}

/**
 * An entity of FileTypeTest whose Doctrine identifier is its code (no property id).
 */
class FileTypeCodedDocument
{
    public mixed $file = null;

    public function __construct(
        public ?string $code,
        public ?string $name,
    ) {
    }
}

/**
 * An entity of FileTypeTest with a composite Doctrine identifier.
 */
class FileTypeCompositeDocument
{
    public mixed $file = null;

    public function __construct(
        public int $order,
        public int $line,
        public ?string $name,
    ) {
    }
}

/**
 * An entity of FileTypeTest whose Doctrine identifier is an association (OneToOne), an entity without __toString().
 */
class FileTypeOwnedDocument
{
    public mixed $file = null;

    public function __construct(
        public object $owner,
        public ?string $name,
    ) {
    }
}

/**
 * A line of a collection in FileTypeTest: its file, downloaded by the route of the application.
 *
 * @extends \Symfony\Component\Form\AbstractType<FileTypeDocument>
 */
class FileTypeLineType extends \Symfony\Component\Form\AbstractType
{
    public function buildForm(\Symfony\Component\Form\FormBuilderInterface $builder, array $options): void
    {
        $builder->add('file', FileType::class, ['download_route' => 'download']);
    }

    public function configureOptions(\Symfony\Component\OptionsResolver\OptionsResolver $resolver): void
    {
        $resolver->setDefault('data_class', FileTypeDocument::class);
    }
}
