<?php

namespace App\Form;

use App\Entity\CategorieFiscale;
use App\Entity\Organisation;
use App\Entity\Produit;
use App\Entity\Rayon;
use App\Repository\CategorieFiscaleRepository;
use App\Repository\RayonRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Positive;

class ProduitType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('libelle', TextType::class, [
                'label' => 'Libellé',
                'empty_data' => '',
                'constraints' => [
                    new NotBlank(),
                    new Length(max: 150),
                ],
            ])
            // prix saisi en euros, stocké en centimes
            ->add('prixTtc', MoneyType::class, [
                'label' => 'Prix TTC',
                'currency' => 'EUR',
                'divisor' => 100,
                'input' => 'integer',
                'empty_data' => '0',
                'constraints' => [
                    new Positive(message: 'Le prix doit être supérieur à zéro.'),
                ],
            ])
            ->add('actif', CheckboxType::class, [
                'label' => 'Actif',
                'required' => false,
            ])
            ->add('rayon', EntityType::class, [
                'class' => Rayon::class,
                'choice_label' => fn(Rayon $rayon) => $rayon->getBoutique()->getNom() . ' - ' . $rayon->getLibelle(),
                'label' => 'Rayon',
                'query_builder' => fn(RayonRepository $repository) => $repository->createQueryBuilder('r')
                    ->join('r.boutique', 'b')
                    ->andWhere('b.organisation = :organisation')
                    ->setParameter('organisation', $options['organisation']->getId(), UuidType::NAME)
                    ->orderBy('b.nom')
                    ->addOrderBy('r.libelle'),
            ])
            ->add('categorieFiscale', EntityType::class, [
                'class' => CategorieFiscale::class,
                'choice_label' => 'libelle',
                'label' => 'Catégorie fiscale',
                'query_builder' => fn(CategorieFiscaleRepository $repository) => $repository->createQueryBuilder('c')
                    ->orderBy('c.libelle'),
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Produit::class,
        ]);
        $resolver->setRequired('organisation');
        $resolver->setAllowedTypes('organisation', Organisation::class);
    }
}
