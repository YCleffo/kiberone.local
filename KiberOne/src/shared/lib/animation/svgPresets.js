export const logoutSvgAnimation = [
    {
        selector: '.logout-arrow',

        keyframes: [
            {
                transform: 'translateX(0)'
            },
            {
                transform: 'translateX(2.8px)',
                offset: 0.58
            },
            {
                transform: 'translateX(1.65px)',
                offset: 0.78
            },
            {
                transform: 'translateX(2px)'
            }
        ],

        duration: 420,
        easing: 'cubic-bezier(0.22, 1, 0.36, 1)'
    }
]
