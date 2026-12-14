<?php

namespace App\Form;

use App\Entity\Boutique;
use App\Entity\Caisse;
use App\Entity\Organisation;
use App\Repository\BoutiqueRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

class CaisseType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('libelle', TextType::class, [
                'label' => 'Libellé',
                'empty_data' => '',
                'constraints' => [
                    new NotBlank(),
                    new Length(max: 50),
                ],
            ])
            ->add('actif', CheckboxType::class, [
                'label' => 'Active',
                'required' => false,
            ])
            // une caisse ne change pas de boutique : ses sessions et son journal restent rattachés à la sienne
            ->add('boutique', EntityType::class, [
                'class' => Boutique::class,
                'choice_label' => 'nom',
                'label' => 'Boutique',
                'disabled' => $builder->getData()?->getId() !== null,
                'query_builder' => fn(BoutiqueRepository $repository) => $repository->createQueryBuilder('b')
                    ->andWhere('b.organisation = :organisation')
                    ->setParameter('organisation', $options['organisation']->getId(), UuidType::NAME)
                    ->orderBy('b.nom'),
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Caisse::class,
        ]);
        $resolver->setRequired('organisation');
        $resolver->setAllowedTypes('organisation', Organisation::class);
    }
}
