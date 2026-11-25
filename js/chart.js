var ctx = document.getElementById('revenueChart').getContext('2d');
var revenueChart = new Chart(ctx, {
    type: 'line', // Type de graphique
    data: {
        labels: ['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'], // Labels pour chaque mois
        datasets: [{
            label: 'Revenus Mensuels (en FCFA)', // Légende des données
            data: [120000, 150000, 170000, 130000, 160000, 190000, 180000, 210000, 220000, 200000, 240000, 260000], // Revenus par mois
            backgroundColor: 'rgba(54, 162, 235, 0.2)',
            borderColor: 'rgba(54, 162, 235, 1)',
            borderWidth: 2,
            fill: true // Remplissage sous la ligne
        }]
    },
    options: {
        plugins: {
            title: {
                display: true,
                text: 'Revenus Annuel du Pressing en 2024', // Titre du graphique
                font: {
                    size: 20
                }
            },
            subtitle: {
                display: true,
                text: 'Représentation mensuelle des revenus en FCFA', // Sous-titre
                font: {
                    size: 16
                },
                padding: {
                    bottom: 10
                }
            }
        },
        scales: {
            x: {
                title: {
                    display: true,
                    text: 'Mois' // Label pour l'axe X
                }
            },
            y: {
                title: {
                    display: true,
                    text: 'Revenus (en FCFA)' // Label pour l'axe Y
                },
                beginAtZero: true // L'axe Y commence à 0
            }
        }
    }
});