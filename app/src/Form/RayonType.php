<?php

namespace App\Form;

use App\Entity\Boutique;
use App\Entity\Organisation;
use App\Entity\Rayon;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Length;
use App\Repository\BoutiqueRepository;
use Symfony\Bridge\Doctrine\Types\UuidType;

class RayonType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $organisation = $options['organisation'];

        $builder
            ->add('libelle', TextType::class, [
                'label' => 'Libellé',
                'empty_data' => '',
                'constraints' => [
                    new NotBlank(),
                    new Length(max: 100),
                ],
            ])
            ->add('boutique', EntityType::class, [
                'class' => Boutique::class,
                'choice_label' => 'nom',
                'label' => 'Boutique',
                'query_builder' => fn(BoutiqueRepository $repository) => $repository->createQueryBuilder('b')
                    ->andWhere('b.organisation = :organisation')
                    ->setParameter('organisation', $organisation->getId(), UuidType::NAME)
                    ->orderBy('b.nom'),
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Rayon::class,
        ]);
        $resolver->setRequired('organisation');
        $resolver->setAllowedTypes('organisation', Organisation::class);
    }
}
