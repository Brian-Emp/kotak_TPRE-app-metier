<?php

namespace App\Form;

use App\Entity\Boutique;
use App\Entity\Organisation;
use App\Entity\Utilisateur;
use App\Repository\BoutiqueRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

class UtilisateurType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // mot de passe obligatoire seulement à la création
        $contraintesMotDePasse = [new Length(min: 8)];
        if ($options['creation']) {
            $contraintesMotDePasse[] = new NotBlank();
        }

        $builder
            ->add('nom', TextType::class, [
                'label' => 'Nom',
                'empty_data' => '',
                'constraints' => [
                    new NotBlank(),
                    new Length(max: 100),
                ],
            ])
            ->add('email', EmailType::class, [
                'label' => 'Courriel',
                'empty_data' => '',
                'constraints' => [
                    new NotBlank(),
                    new Email(),
                    new Length(max: 180),
                ],
            ])
            ->add('role', ChoiceType::class, [
                'label' => 'Rôle',
                'mapped' => false,
                'choices' => [
                    'Gérante' => 'ROLE_GERANTE',
                    'Responsable' => 'ROLE_RESPONSABLE',
                    'Caissier' => 'ROLE_CAISSIER',
                    'Comptable' => 'ROLE_COMPTABLE',
                ],
                'constraints' => [
                    new NotBlank(),
                ],
            ])
            ->add('boutique', EntityType::class, [
                'class' => Boutique::class,
                'choice_label' => 'nom',
                'label' => 'Boutique',
                'required' => false,
                'placeholder' => 'Aucune',
                'query_builder' => fn(BoutiqueRepository $repository) => $repository->createQueryBuilder('b')
                    ->andWhere('b.organisation = :organisation')
                    ->setParameter('organisation', $options['organisation']->getId(), UuidType::NAME)
                    ->orderBy('b.nom'),
            ])
            ->add('actif', CheckboxType::class, [
                'label' => 'Actif',
                'required' => false,
            ])
            ->add('motDePasse', PasswordType::class, [
                'label' => $options['creation'] ? 'Mot de passe' : 'Mot de passe (laisser vide pour ne pas le changer)',
                'mapped' => false,
                'required' => $options['creation'],
                'constraints' => $contraintesMotDePasse,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Utilisateur::class,
            'creation' => false,
        ]);
        $resolver->setAllowedTypes('creation', 'bool');
        $resolver->setRequired('organisation');
        $resolver->setAllowedTypes('organisation', Organisation::class);
    }
}
