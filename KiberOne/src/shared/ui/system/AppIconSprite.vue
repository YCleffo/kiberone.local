<template>
    <svg class="app-icon-sprite" aria-hidden="true" focusable="false" style="display: none">
        <defs>
            <symbol id="icon-admin-panel" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M3 10.4167C3 7.21907 3 5.62028 3.37752 5.08241C3.75503 4.54454 5.25832 4.02996 8.26491 3.00079L8.83772 2.80472C10.405 2.26824 11.1886 2 12 2C12.8114 2 13.595 2.26824 15.1623 2.80472L15.7351 3.00079C18.7417 4.02996 20.245 4.54454 20.6225 5.08241C21 5.62028 21 7.21907 21 10.4167C21 10.8996 21 11.4234 21 11.9914C21 17.6294 16.761 20.3655 14.1014 21.5273C13.38 21.8424 13.0193 22 12 22C10.9807 22 10.62 21.8424 9.89856 21.5273C7.23896 20.3655 3 17.6294 3 11.9914C3 11.4234 3 10.8996 3 10.4167Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <circle
                    cx="12"
                    cy="9"
                    r="2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M16 15C16 16.1046 16 17 12 17C8 17 8 16.1046 8 15C8 13.8954 9.79086 13 12 13C14.2091 13 16 13.8954 16 15Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-arrow-down" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M19 9L12 15L5 9"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-attach-audio" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M9 19C9 20.6569 7.65685 22 6 22C4.34315 22 3 20.6569 3 19C3 17.3431 4.34315 16 6 16C7.65685 16 9 17.3431 9 19Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M21 17C21 18.6569 19.6569 20 18 20C16.3431 20 15 18.6569 15 17C15 15.3431 16.3431 14 18 14C19.6569 14 21 15.3431 21 17Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M9 19V8"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M21 17V6"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M15.7351 3.75466L11.7351 5.08799C10.4151 5.52801 9.75503 5.74801 9.37752 6.27179C9 6.79556 9 7.49128 9 8.88273V11.9997L21 7.99969V7.54939C21 5.01693 21 3.7507 20.1694 3.15206C19.3388 2.55341 18.1376 2.95383 15.7351 3.75466Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-attach-doc" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M6 14.5H14"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M6 18H11.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-attach-image" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M2 12C2 7.28595 2 4.92893 3.46447 3.46447C4.92893 2 7.28595 2 12 2C16.714 2 19.0711 2 20.5355 3.46447C22 4.92893 22 7.28595 22 12C22 16.714 22 19.0711 20.5355 20.5355C19.0711 22 16.714 22 12 22C7.28595 22 4.92893 22 3.46447 20.5355C2 19.0711 2 16.714 2 12Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <circle
                    cx="16"
                    cy="8"
                    r="2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M2 12.5001L3.75159 10.9675C4.66286 10.1702 6.03628 10.2159 6.89249 11.0721L11.1822 15.3618C11.8694 16.0491 12.9512 16.1428 13.7464 15.5839L14.0446 15.3744C15.1888 14.5702 16.7369 14.6634 17.7765 15.599L21 18.5001"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-attach-video" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M2 11.5C2 8.21252 2 6.56878 2.90796 5.46243C3.07418 5.25989 3.25989 5.07418 3.46243 4.90796C4.56878 4 6.21252 4 9.5 4C12.7875 4 14.4312 4 15.5376 4.90796C15.7401 5.07418 15.9258 5.25989 16.092 5.46243C17 6.56878 17 8.21252 17 11.5V12.5C17 15.7875 17 17.4312 16.092 18.5376C15.9258 18.7401 15.7401 18.9258 15.5376 19.092C14.4312 20 12.7875 20 9.5 20C6.21252 20 4.56878 20 3.46243 19.092C3.25989 18.9258 3.07418 18.7401 2.90796 18.5376C2 17.4312 2 15.7875 2 12.5V11.5Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M17 9.50019L17.6584 9.17101C19.6042 8.19807 20.5772 7.7116 21.2886 8.15127C22 8.59094 22 9.67872 22 11.8543V12.1461C22 14.3217 22 15.4094 21.2886 15.8491C20.5772 16.2888 19.6042 15.8023 17.6584 14.8294L17 14.5002V9.50019Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-attendance" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M2 12C2 8.22876 2 6.34315 3.17157 5.17157C4.34315 4 6.22876 4 10 4H14C17.7712 4 19.6569 4 20.8284 5.17157C22 6.34315 22 8.22876 22 12V14C22 17.7712 22 19.6569 20.8284 20.8284C19.6569 22 17.7712 22 14 22H10C6.22876 22 4.34315 22 3.17157 20.8284C2 19.6569 2 17.7712 2 14V12Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M7 4V2.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M17 4V2.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <circle
                    cx="16.5"
                    cy="16.5"
                    r="1.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M2.5 9H21.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-attendance-alt" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M16 4C18.175 4.01211 19.3529 4.10856 20.1213 4.87694C21 5.75562 21 7.16983 21 9.99826V15.9983C21 18.8267 21 20.2409 20.1213 21.1196C19.2426 21.9983 17.8284 21.9983 15 21.9983H9C6.17157 21.9983 4.75736 21.9983 3.87868 21.1196C3 20.2409 3 18.8267 3 15.9983V9.99826C3 7.16983 3 5.75562 3.87868 4.87694C4.64706 4.10856 5.82497 4.01211 8 4"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M9 13.4L10.7143 15L15 11"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <path
                    d="M8 3.5C8 2.67157 8.67157 2 9.5 2H14.5C15.3284 2 16 2.67157 16 3.5V4.5C16 5.32843 15.3284 6 14.5 6H9.5C8.67157 6 8 5.32843 8 4.5V3.5Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-audio-collapse" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M2 12C2 7.28595 2 4.92893 3.46447 3.46447C4.92893 2 7.28595 2 12 2C16.714 2 19.0711 2 20.5355 3.46447C22 4.92893 22 7.28595 22 12C22 16.714 22 19.0711 20.5355 20.5355C19.0711 22 16.714 22 12 22C7.28595 22 4.92893 22 3.46447 20.5355C2 19.0711 2 16.714 2 12Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M10.5 16.5V13.5H7.5M10.5 13.5L7 17"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <path
                    d="M13.5 7.5V10.5H16.5M13.5 10.5L17 7"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-audio-equalizer" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M9.5 14C11.1569 14 12.5 15.3431 12.5 17C12.5 18.6568 11.1569 20 9.5 20C7.84315 20 6.5 18.6568 6.5 17C6.5 15.3431 7.84315 14 9.5 14Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M14.5 3.99998C12.8431 3.99998 11.5 5.34312 11.5 6.99998C11.5 8.65683 12.8431 9.99998 14.5 9.99998C16.1569 9.99998 17.5 8.65683 17.5 6.99998C17.5 5.34312 16.1569 3.99998 14.5 3.99998Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M15 16.9585L22 16.9585"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M9 6.9585L2 6.9585"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M2 16.9585L4 16.9585"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M22 6.9585L20 6.9585"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-audio-expand" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M2 12C2 7.28595 2 4.92893 3.46447 3.46447C4.92893 2 7.28595 2 12 2C16.714 2 19.0711 2 20.5355 3.46447C22 4.92893 22 7.28595 22 12C22 16.714 22 19.0711 20.5355 20.5355C19.0711 22 16.714 22 12 22C7.28595 22 4.92893 22 3.46447 20.5355C2 19.0711 2 16.714 2 12Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M17 10V7H14M17 7L13.5 10.5M7 14V17H10M7 17L10.5 13.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-audio-next" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M16.6598 9.35258C18.4467 10.5065 18.4467 13.4935 16.6598 14.6474L5.87083 21.6145C4.13419 22.736 2 21.2763 2 18.9671L2 5.0329C2 2.72368 4.13419 1.26402 5.87083 2.38548L16.6598 9.35258Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M22 5V19"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-audio-prev" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M7.34016 9.35258C5.55328 10.5065 5.55328 13.4935 7.34015 14.6474L18.1292 21.6145C19.8658 22.736 22 21.2763 22 18.9671L22 5.0329C22 2.72368 19.8658 1.26402 18.1292 2.38548L7.34016 9.35258Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M2 5V19"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-audio-repeat" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M9.5 19H9.00028C5.13428 19 2 15.866 2 12C2 8.13401 5.13401 5 9 5H11L9 3"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <path
                    d="M15 21L13 19H15C18.866 19 22 15.866 22 12C22 8.13401 18.866 5 15 5H14.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-audio-repeat-one" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M9.5 19H9.00028C5.13428 19 2 15.866 2 12C2 8.13401 5.13401 5 9 5H11L9 3"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <path
                    d="M15 21L13 19H15C18.866 19 22 15.866 22 12C22 8.13401 18.866 5 15 5H14.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <path
                    d="M10.5 11.5L12 10V14"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-audio-volume-high" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M1.53479 10.9714C1.60847 9.76255 1.64531 9.15814 1.95854 8.57679C2.24473 8.04563 2.7923 7.53042 3.33988 7.27707C3.93921 6.99979 4.62617 6.99979 6.00008 6.99979C6.51215 6.99979 6.76819 6.99979 7.0162 6.95791C7.26138 6.9165 7.50046 6.84478 7.72795 6.74438C7.95806 6.64283 8.17181 6.50189 8.59932 6.22002L8.81825 6.07566C11.3612 4.39898 12.6327 3.56063 13.7001 3.92487C13.9047 3.9947 14.1028 4.09551 14.2797 4.21984C15.2024 4.86829 15.2725 6.37699 15.4127 9.3944C15.4646 10.5117 15.5 11.4679 15.5 11.9998C15.5 12.5317 15.4646 13.4879 15.4127 14.6052C15.2725 17.6226 15.2024 19.1313 14.2797 19.7797C14.1028 19.9041 13.9047 20.0049 13.7001 20.0747C12.6327 20.4389 11.3612 19.6006 8.81825 17.9239L8.59932 17.7796C8.17181 17.4977 7.95806 17.3567 7.72795 17.2552C7.50046 17.1548 7.26138 17.0831 7.0162 17.0417C6.76819 16.9998 6.51215 16.9998 6.00008 16.9998C4.62617 16.9998 3.93921 16.9998 3.33988 16.7225C2.7923 16.4692 2.24473 15.9539 1.95854 15.4228C1.64531 14.8414 1.60847 14.237 1.53479 13.0282C1.51299 12.6706 1.5 12.3222 1.5 11.9998C1.5 11.6774 1.51299 11.329 1.53479 10.9714Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M20 6C20 6 21.5 7.8 21.5 12C21.5 16.2 20 18 20 18"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M18 9C18 9 18.5 9.9 18.5 12C18.5 14.1 18 15 18 15"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-audio-volume-mute" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M15.5 11.9998C15.5 12.5317 15.4646 13.4879 15.4127 14.6052C15.2725 17.6226 15.2024 19.1313 14.2797 19.7797C14.1028 19.9041 13.9047 20.0049 13.7001 20.0747C12.7327 20.4048 11.5975 19.747 9.5 18.3725M7.0162 17.0417C6.76819 16.9998 6.51215 16.9998 6.00008 16.9998C4.62617 16.9998 3.93921 16.9998 3.33988 16.7225C2.7923 16.4692 2.24473 15.9539 1.95854 15.4228C1.64531 14.8414 1.60847 14.237 1.53479 13.0282C1.51299 12.6706 1.5 12.3222 1.5 11.9998C1.5 11.6774 1.51299 11.329 1.53479 10.9714C1.60847 9.76255 1.64531 9.15814 1.95854 8.57679C2.24473 8.04563 2.7923 7.53042 3.33988 7.27707C3.93921 6.99979 4.62617 6.99979 6.00008 6.99979C6.51215 6.99979 6.76819 6.99979 7.0162 6.95791C7.26138 6.9165 7.50046 6.84478 7.72795 6.74438C7.95806 6.64283 8.17181 6.50189 8.59932 6.22002L8.81825 6.07566C11.3612 4.39898 12.6327 3.56063 13.7001 3.92487C13.9047 3.9947 14.1028 4.09551 14.2797 4.21984C15.115 4.80685 15.2516 6.09882 15.374 8.57679"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M20 18C20 18 21.5 16.2 21.5 12C21.5 9.56658 20.9965 7.93882 20.5729 7"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M18 15C18 15 18.5 14.1 18.5 12C18.5 11.1381 18.4158 10.4784 18.3165 10"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M22 2L2 22"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-back-arrow" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M20 12H4M10 18L4 12L10 6"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-bell" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M18.7491 9.70957V9.00496C18.7491 5.13623 15.7274 2 12 2C8.27256 2 5.25087 5.13623 5.25087 9.00496V9.70957C5.25087 10.5552 5.00972 11.3818 4.5578 12.0854L3.45036 13.8095C2.43882 15.3843 3.21105 17.5249 4.97036 18.0229C9.57274 19.3257 14.4273 19.3257 19.0296 18.0229C20.789 17.5249 21.5612 15.3843 20.5496 13.8095L19.4422 12.0854C18.9903 11.3818 18.7491 10.5552 18.7491 9.70957Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M7.5 19C8.15503 20.7478 9.92246 22 12 22C14.0775 22 15.845 20.7478 16.5 19"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-birthday" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M22 12H2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M12 2V22"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13 12C13 14.2091 14.7909 16 17 16"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M11 12C11 14.2091 9.20914 16 7 16"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M12 10.0352C12 8.54529 13.014 7.24659 14.4594 6.88524C16.0631 6.48431 17.5158 7.93697 17.1148 9.5407C16.7535 10.9861 15.4548 12.0001 13.9649 12.0001H12V10.0352Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M12.0001 10.0352C12.0001 8.54529 10.9861 7.24659 9.5407 6.88524C7.93698 6.48431 6.48431 7.93697 6.88524 9.5407C7.24659 10.9861 8.54529 12.0001 10.0352 12.0001H12.0001V10.0352Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M2 12C2 7.28595 2 4.92893 3.46447 3.46447C4.92893 2 7.28595 2 12 2C16.714 2 19.0711 2 20.5355 3.46447C22 4.92893 22 7.28595 22 12C22 16.714 22 19.0711 20.5355 20.5355C19.0711 22 16.714 22 12 22C7.28595 22 4.92893 22 3.46447 20.5355C2 19.0711 2 16.714 2 12Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-calendar" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M2 12C2 8.22876 2 6.34315 3.17157 5.17157C4.34315 4 6.22876 4 10 4H14C17.7712 4 19.6569 4 20.8284 5.17157C22 6.34315 22 8.22876 22 12V14C22 17.7712 22 19.6569 20.8284 20.8284C19.6569 22 17.7712 22 14 22H10C6.22876 22 4.34315 22 3.17157 20.8284C2 19.6569 2 17.7712 2 14V12Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M7 4V2.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M17 4V2.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M2.5 9H21.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M17 13H17.0001"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <path
                    d="M12 13H12.0001"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <path
                    d="M7 13H7.0001"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <path
                    d="M17 17.0234H17.0001"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <path
                    d="M12 17.0234H12.0001"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <path
                    d="M7 17.0234H7.0001"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-call-audio" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M7.6677 16.3323C4.41713 13.0817 3.93421 9.84124 4.00655 7.93311"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M7.6675 16.3323C10.9181 19.5829 14.1586 20.0658 16.0667 19.9934C17.2002 19.9505 18.2256 19.2992 19.0626 18.4622C20.4555 17.0692 20.2684 14.8468 18.6836 13.9624L17.5207 13.3134C16.4712 12.7277 15.0945 12.9628 14.172 13.8853C14.172 13.8853 13.053 15.0042 11.0243 12.9755C8.99557 10.9467 10.1145 9.8278 10.1145 9.8278C11.037 8.90533 11.2721 7.52858 10.6864 6.4791L10.0374 5.31617C9.15297 3.73144 6.93055 3.54428 5.5376 4.93723C4.7006 5.77423 4.04932 6.7996 4.00635 7.93309"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-call-mic" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M7 8C7 5.23858 9.23858 3 12 3C14.7614 3 17 5.23858 17 8V11C17 13.7614 14.7614 16 12 16C9.23858 16 7 13.7614 7 11V8Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13 8L17 8"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13 11L17 11"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M20 10V11C20 15.4183 16.4183 19 12 19C7.58172 19 4 15.4183 4 11V10"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M12 19V22"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-chat" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M12 22C17.5228 22 22 17.5228 22 12C22 6.47715 17.5228 2 12 2C6.47715 2 2 6.47715 2 12C2 13.5997 2.37562 15.1116 3.04346 16.4525C3.22094 16.8088 3.28001 17.2161 3.17712 17.6006L2.58151 19.8267C2.32295 20.793 3.20701 21.677 4.17335 21.4185L6.39939 20.8229C6.78393 20.72 7.19121 20.7791 7.54753 20.9565C8.88837 21.6244 10.4003 22 12 22Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M8 10.5H16"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M8 14H13.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-chat-add" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M12 22C17.5228 22 22 17.5228 22 12C22 6.47715 17.5228 2 12 2C6.47715 2 2 6.47715 2 12C2 13.5997 2.37562 15.1116 3.04346 16.4525C3.22094 16.8088 3.28001 17.2161 3.17712 17.6006L2.58151 19.8267C2.32295 20.793 3.20701 21.677 4.17335 21.4185L6.39939 20.8229C6.78393 20.72 7.19121 20.7791 7.54753 20.9565C8.88837 21.6244 10.4003 22 12 22Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M15 12L12 12M12 12L9 12M12 12L12 9M12 12L12 15"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-check" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M5 13L9 17L19 7"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-checkmark" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M5 13L9 17L19 7"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-check-circle" viewBox="0 0 24 24" fill="none" overflow="visible">
                <circle
                    cx="12"
                    cy="12"
                    r="10"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M8.5 12.5L10.5 14.5L15.5 9.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-check-double" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M4 12.9L7.14286 16.5L15 7.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <path
                    d="M20 7.5625L11.4283 16.5625L11 16"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-checkbox-check" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M5 13L9 17L19 7"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-checkbox-frame" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M18.6169 2.40487C19.4062 2.62149 20.0251 2.95402 20.5355 3.46447C21.0457 3.97463 21.3781 4.59312 21.5948 5.38184M14.2227 2.00736C13.5461 2 12.8076 2 12 2C11.1924 2 10.4539 2 9.7773 2.00736M21.5952 18.6167C21.3786 19.406 21.0461 20.0249 20.5356 20.5354C20.0254 21.0455 19.407 21.378 18.6182 21.5946M21.9926 14.2228C22 13.5461 22 12.8077 22 12C22 11.1924 22 10.454 21.9926 9.77734M5.3833 21.5952C4.59397 21.3786 3.97509 21.0461 3.46464 20.5356C2.95447 20.0254 2.62203 19.407 2.4054 18.6182M9.77725 21.9926C10.4539 22 11.1923 22 12 22C12.8076 22 13.546 22 14.2227 21.9926M2.40478 5.3833C2.62141 4.59397 2.95394 3.97509 3.46438 3.46464C3.97455 2.95447 4.59304 2.62203 5.38176 2.4054M2.00736 9.77725C2 10.4539 2 11.1923 2 12C2 12.8076 2 13.546 2.00736 14.2227"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-clock" viewBox="0 0 24 24" fill="none" overflow="visible">
                <circle
                    cx="12"
                    cy="12"
                    r="10"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M12 8V12L14.5 14.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-clock-off" viewBox="0 0 24 24" fill="none" overflow="visible">
                <circle
                    cx="12"
                    cy="13"
                    r="9"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M14.1215 15.1216L12.0002 13.0002M12.0002 13.0002L9.87891 10.8789M12.0002 13.0002L14.1216 10.8789M12.0002 13.0002L9.87892 15.1215"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.5 4.5L7.50002 2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <path
                    d="M20.5 4.5L16.5 2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-close" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M19.0068 5L5.00684 19"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M19 19L5 5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-close-cross" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M19.0068 5L5.00684 19"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M19 19L5 5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-close-modal" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M2 12C2 7.28595 2 4.92893 3.46447 3.46447C4.92893 2 7.28595 2 12 2C16.714 2 19.0711 2 20.5355 3.46447C22 4.92893 22 7.28595 22 12C22 16.714 22 19.0711 20.5355 20.5355C19.0711 22 16.714 22 12 22C7.28595 22 4.92893 22 3.46447 20.5355C2 19.0711 2 16.714 2 12Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M14.5 9.50002L9.5 14.5M9.49998 9.5L14.5 14.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-close-small" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M19.0068 5L5.00684 19"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M19 19L5 5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-cross" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M19.0068 5L5.00684 19"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M19 19L5 5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-cursor-off" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M5 9C5 5.13401 8.13401 2 12 2C15.866 2 19 5.13401 19 9V15C19 18.866 15.866 22 12 22C8.13401 22 5 18.866 5 15V9Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M12 5V8"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-cursor-on" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M16.5744 19.1999L12.6361 15.2616L11.4334 16.4643C10.2022 17.6955 9.58656 18.3111 8.92489 18.1658C8.26322 18.0204 7.96225 17.2035 7.3603 15.5696L5.3527 10.1205C4.15187 6.86106 3.55146 5.23136 4.39141 4.39141C5.23136 3.55146 6.86106 4.15187 10.1205 5.35271L15.5696 7.3603C17.2035 7.96225 18.0204 8.26322 18.1658 8.92489C18.3111 9.58656 17.6955 10.2022 16.4643 11.4334L15.2616 12.6361L19.1999 16.5744C19.6077 16.9821 19.8116 17.186 19.9058 17.4135C20.0314 17.7168 20.0314 18.0575 19.9058 18.3608C19.8116 18.5882 19.6077 18.7921 19.1999 19.1999C18.7921 19.6077 18.5882 19.8116 18.3608 19.9058C18.0575 20.0314 17.7168 20.0314 17.4135 19.9058C17.186 19.8116 16.9821 19.6077 16.5744 19.1999Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-cyberon" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M6 10H10"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <path
                    d="M20.8333 11H18.2308C16.4465 11 15 12.3431 15 14C15 15.6569 16.4465 17 18.2308 17H20.8333C20.9167 17 20.9583 17 20.9935 16.9979C21.5328 16.965 21.9623 16.5662 21.9977 16.0654C22 16.0327 22 15.994 22 15.9167V12.0833C22 12.006 22 11.9673 21.9977 11.9346C21.9623 11.4338 21.5328 11.035 20.9935 11.0021C20.9583 11 20.9167 11 20.8333 11Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M20.965 11C20.8873 9.1277 20.6366 7.97975 19.8284 7.17157C18.6569 6 16.7712 6 13 6H10C6.22876 6 4.34315 6 3.17157 7.17157C2 8.34315 2 10.2288 2 14C2 17.7712 2 19.6569 3.17157 20.8284C4.34315 22 6.22876 22 10 22H13C16.7712 22 18.6569 22 19.8284 20.8284C20.6366 20.0203 20.8873 18.8723 20.965 17"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M5.81348 6.12127C5.8756 6.08085 5.93772 6.04042 5.99984 6L9.73532 3.52313C10.7873 2.82562 12.2124 2.82562 13.2644 3.52313L16.9998 6C17.0605 6.04026 17.1211 6.08051 17.1818 6.12077"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M17.9912 14H18.0002"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-dots-horizontal" viewBox="0 0 24 24" fill="none" overflow="visible">
                <circle
                    cx="5"
                    cy="12"
                    r="2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <circle
                    cx="12"
                    cy="12"
                    r="2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <circle
                    cx="19"
                    cy="12"
                    r="2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-download" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M17 9.00195C19.175 9.01406 20.3529 9.11051 21.1213 9.8789C22 10.7576 22 12.1718 22 15.0002V16.0002C22 18.8286 22 20.2429 21.1213 21.1215C20.2426 22.0002 18.8284 22.0002 16 22.0002H8C5.17157 22.0002 3.75736 22.0002 2.87868 21.1215C2 20.2429 2 18.8286 2 16.0002L2 15.0002C2 12.1718 2 10.7576 2.87868 9.87889C3.64706 9.11051 4.82497 9.01406 7 9.00195"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M12 2L12 15M15 11.5L12 15L9 11.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-edit" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M14.3601 4.07866L15.2869 3.15178C16.8226 1.61607 19.3125 1.61607 20.8482 3.15178C22.3839 4.68748 22.3839 7.17735 20.8482 8.71306L19.9213 9.63993M14.3601 4.07866C14.3601 4.07866 14.4759 6.04828 16.2138 7.78618C17.9517 9.52407 19.9213 9.63993 19.9213 9.63993M19.9213 9.63993L11.4001 18.1612C10.8229 18.7383 10.5344 19.0269 10.2162 19.2751C9.84082 19.5679 9.43469 19.8189 9.00498 20.0237C8.6407 20.1973 8.25352 20.3263 7.47918 20.5844L4.19792 21.6782L3.39584 21.9456C3.01478 22.0726 2.59466 21.9734 2.31063 21.6894C2.0266 21.4053 1.92743 20.9852 2.05445 20.6042L2.32181 19.8021L3.41556 16.5208C3.67368 15.7465 3.80273 15.3593 3.97634 14.995C4.18114 14.5653 4.43213 14.1592 4.7249 13.7838C4.97308 13.4656 5.26166 13.1771 5.83882 12.5999L14.3601 4.07866M4.19792 21.6782L2.32181 19.8021"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-eye" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M3.27489 15.2957C2.42496 14.1915 2 13.6394 2 12C2 10.3606 2.42496 9.80853 3.27489 8.70433C4.97196 6.49956 7.81811 4 12 4C16.1819 4 19.028 6.49956 20.7251 8.70433C21.575 9.80853 22 10.3606 22 12C22 13.6394 21.575 14.1915 20.7251 15.2957C19.028 17.5004 16.1819 20 12 20C7.81811 20 4.97196 17.5004 3.27489 15.2957Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M15 12C15 13.6569 13.6569 15 12 15C10.3431 15 9 13.6569 9 12C9 10.3431 10.3431 9 12 9C13.6569 9 15 10.3431 15 12Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-eye-slash" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M12 14C5 14 2 7 2 7M22 7C22 7 21.0586 9.19661 19 11.1288C18.0872 11.9856 16.9547 12.7904 15.5872 13.3287C14.5334 13.7435 13.34 14 12 14M12 14V16.5M15.5872 13.3287L17 15.5M19 11.1288L20.5 12.6288M8.41281 13.3287L7 15.5M5 11.1288L3.5 12.6288"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-file-ai" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M8 10H6.5C5.67157 10 5 10.6716 5 11.5C5 12.3284 5.67157 13 6.5 13M8 10V13M8 10H9.5C10.3284 10 11 10.6716 11 11.5C11 12.3284 10.3284 13 9.5 13M8 13H6.5M8 13V16M8 13H9.5M6.5 13C5.67157 13 5 13.6716 5 14.5C5 15.3284 5.67157 16 6.5 16M8 16H6.5M8 16V17.5C8 18.3284 7.32843 19 6.5 19C5.67157 19 5 18.3284 5 17.5C5 16.6716 5.67157 16 6.5 16M9.5 13C8.67157 13 8 13.6716 8 14.5C8 15.3284 8.67157 16 9.5 16C10.3284 16 11 15.3284 11 14.5C11 13.6716 10.3284 13 9.5 13Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-avi" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M5.62305 14.8629C5.62305 13.6791 5.62305 13.0871 5.95001 12.6887C6.00986 12.6158 6.07674 12.5489 6.14967 12.4891C6.54808 12.1621 7.14 12.1621 8.32383 12.1621C9.50767 12.1621 10.0996 12.1621 10.498 12.4891C10.5709 12.5489 10.6378 12.6158 10.6977 12.6887C11.0246 13.0871 11.0246 13.6791 11.0246 14.8629V15.223C11.0246 16.4068 11.0246 16.9988 10.6977 17.3972C10.6378 17.4701 10.5709 17.537 10.498 17.5968C10.0996 17.9238 9.50767 17.9238 8.32383 17.9238C7.14 17.9238 6.54808 17.9238 6.14967 17.5968C6.07674 17.537 6.00986 17.4701 5.95001 17.3972C5.62305 16.9988 5.62305 16.4068 5.62305 15.223V14.8629Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M11.0254 14.1421L11.2625 14.0236C11.9632 13.6732 12.3136 13.498 12.5697 13.6563C12.8259 13.8147 12.8259 14.2064 12.8259 14.9898V15.0949C12.8259 15.8783 12.8259 16.2701 12.5697 16.4284C12.3136 16.5867 11.9632 16.4115 11.2625 16.0612L11.0254 15.9426V14.1421Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-bmp" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M2 12C2 7.28595 2 4.92893 3.46447 3.46447C4.92893 2 7.28595 2 12 2C16.714 2 19.0711 2 20.5355 3.46447C22 4.92893 22 7.28595 22 12C22 16.714 22 19.0711 20.5355 20.5355C19.0711 22 16.714 22 12 22C7.28595 22 4.92893 22 3.46447 20.5355C2 19.0711 2 16.714 2 12Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <circle
                    cx="16"
                    cy="8"
                    r="2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M2 12.5001L3.75159 10.9675C4.66286 10.1702 6.03628 10.2159 6.89249 11.0721L11.1822 15.3618C11.8694 16.0491 12.9512 16.1428 13.7464 15.5839L14.0446 15.3744C15.1888 14.5702 16.7369 14.6634 17.7765 15.599L21 18.5001"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-file-crd" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-csv" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M5.11865 14.3686C5.11865 12.8105 5.11865 12.0315 5.60268 11.5475C6.0867 11.0635 6.86572 11.0635 8.42377 11.0635H10.0763C11.6344 11.0635 12.4134 11.0635 12.8974 11.5475C13.3815 12.0315 13.3815 12.8105 13.3815 14.3686V15.1949C13.3815 16.7529 13.3815 17.532 12.8974 18.016C12.4134 18.5 11.6344 18.5 10.0763 18.5H8.42377C6.86572 18.5 6.0867 18.5 5.60268 18.016C5.11865 17.532 5.11865 16.7529 5.11865 15.1949V14.3686Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M5.11865 14.3457H13.3813"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M8.48779 11.0635L8.48779 18.4999"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-dll" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M7.74889 11.9281C8.48148 11.4943 8.84778 11.2773 9.25 11.2773C9.65222 11.2773 10.0185 11.4943 10.7511 11.9281L10.9989 12.0748C11.7315 12.5087 12.0978 12.7256 12.2989 13.0829C12.5 13.4402 12.5 13.874 12.5 14.7417V15.0352C12.5 15.9029 12.5 16.3367 12.2989 16.694C12.0978 17.0513 11.7315 17.2682 10.9989 17.7021L10.7511 17.8488C10.0185 18.2826 9.65222 18.4996 9.25 18.4996C8.84778 18.4996 8.48148 18.2826 7.74889 17.8488L7.50111 17.7021C6.76852 17.2682 6.40222 17.0513 6.20111 16.694C6 16.3367 6 15.9029 6 15.0352V14.7417C6 13.874 6 13.4402 6.20111 13.0829C6.40222 12.7256 6.76852 12.5087 7.50111 12.0748L7.74889 11.9281Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <circle
                    cx="9.24935"
                    cy="14.889"
                    r="1.08333"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-doc" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M6 14.5H14"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M6 18H11.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-docx" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M6 14.5H14"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M6 18H11.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-dwg" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M8 10H6.5C5.67157 10 5 10.6716 5 11.5C5 12.3284 5.67157 13 6.5 13M8 10V13M8 10H9.5C10.3284 10 11 10.6716 11 11.5C11 12.3284 10.3284 13 9.5 13M8 13H6.5M8 13V16M8 13H9.5M6.5 13C5.67157 13 5 13.6716 5 14.5C5 15.3284 5.67157 16 6.5 16M8 16H6.5M8 16V17.5C8 18.3284 7.32843 19 6.5 19C5.67157 19 5 18.3284 5 17.5C5 16.6716 5.67157 16 6.5 16M9.5 13C8.67157 13 8 13.6716 8 14.5C8 15.3284 8.67157 16 9.5 16C10.3284 16 11 15.3284 11 14.5C11 13.6716 10.3284 13 9.5 13Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-eps" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M8 10H6.5C5.67157 10 5 10.6716 5 11.5C5 12.3284 5.67157 13 6.5 13M8 10V13M8 10H9.5C10.3284 10 11 10.6716 11 11.5C11 12.3284 10.3284 13 9.5 13M8 13H6.5M8 13V16M8 13H9.5M6.5 13C5.67157 13 5 13.6716 5 14.5C5 15.3284 5.67157 16 6.5 16M8 16H6.5M8 16V17.5C8 18.3284 7.32843 19 6.5 19C5.67157 19 5 18.3284 5 17.5C5 16.6716 5.67157 16 6.5 16M9.5 13C8.67157 13 8 13.6716 8 14.5C8 15.3284 8.67157 16 9.5 16C10.3284 16 11 15.3284 11 14.5C11 13.6716 10.3284 13 9.5 13Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-exe" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M16.0146 18.5H11.0146M6.01465 13.5L6.24905 13.6953C7.53073 14.7634 8.17157 15.2974 8.17157 16C8.17157 16.7026 7.53073 17.2366 6.24905 18.3047L6.01465 18.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-flv" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M5.62305 14.8629C5.62305 13.6791 5.62305 13.0871 5.95001 12.6887C6.00986 12.6158 6.07674 12.5489 6.14967 12.4891C6.54808 12.1621 7.14 12.1621 8.32383 12.1621C9.50767 12.1621 10.0996 12.1621 10.498 12.4891C10.5709 12.5489 10.6378 12.6158 10.6977 12.6887C11.0246 13.0871 11.0246 13.6791 11.0246 14.8629V15.223C11.0246 16.4068 11.0246 16.9988 10.6977 17.3972C10.6378 17.4701 10.5709 17.537 10.498 17.5968C10.0996 17.9238 9.50767 17.9238 8.32383 17.9238C7.14 17.9238 6.54808 17.9238 6.14967 17.5968C6.07674 17.537 6.00986 17.4701 5.95001 17.3972C5.62305 16.9988 5.62305 16.4068 5.62305 15.223V14.8629Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M11.0254 14.1421L11.2625 14.0236C11.9632 13.6732 12.3136 13.498 12.5697 13.6563C12.8259 13.8147 12.8259 14.2064 12.8259 14.9898V15.0949C12.8259 15.8783 12.8259 16.2701 12.5697 16.4284C12.3136 16.5867 11.9632 16.4115 11.2625 16.0612L11.0254 15.9426V14.1421Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-gif" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M2 12C2 7.28595 2 4.92893 3.46447 3.46447C4.92893 2 7.28595 2 12 2C16.714 2 19.0711 2 20.5355 3.46447C22 4.92893 22 7.28595 22 12C22 16.714 22 19.0711 20.5355 20.5355C19.0711 22 16.714 22 12 22C7.28595 22 4.92893 22 3.46447 20.5355C2 19.0711 2 16.714 2 12Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <circle
                    cx="16"
                    cy="8"
                    r="2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M2 12.5001L3.75159 10.9675C4.66286 10.1702 6.03628 10.2159 6.89249 11.0721L11.1822 15.3618C11.8694 16.0491 12.9512 16.1428 13.7464 15.5839L14.0446 15.3744C15.1888 14.5702 16.7369 14.6634 17.7765 15.599L21 18.5001"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-file-html" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M7 14L6 15L7 16M11.5 16L12.5 17L11.5 18M10 14L8.5 18"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-iso" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M3 10C3 6.22876 3 4.34315 4.17157 3.17157C5.34315 2 7.22876 2 11 2H13C16.7712 2 18.6569 2 19.8284 3.17157C21 4.34315 21 6.22876 21 10V14C21 17.7712 21 19.6569 19.8284 20.8284C18.6569 22 16.7712 22 13 22H11C7.22876 22 5.34315 22 4.17157 20.8284C3 19.6569 3 17.7712 3 14V10Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M9.5 15.5V15.375C9.5 14.8918 9.89175 14.5 10.375 14.5H13.625C14.1082 14.5 14.5 14.8918 14.5 15.375V15.5C14.5 16.8807 13.3807 18 12 18C10.6193 18 9.5 16.8807 9.5 15.5Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M9.5 3C9.5 2.5286 9.5 2.29289 9.64645 2.14645C9.79289 2 10.0286 2 10.5 2H11C11.4714 2 11.7071 2 11.8536 2.14645C12 2.29289 12 2.5286 12 3V3.5C12 3.9714 12 4.20711 11.8536 4.35355C11.7071 4.5 11.4714 4.5 11 4.5H10.5C10.0286 4.5 9.79289 4.5 9.64645 4.35355C9.5 4.20711 9.5 3.9714 9.5 3.5V3Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M9.5 8C9.5 7.5286 9.5 7.29289 9.64645 7.14645C9.79289 7 10.0286 7 10.5 7H11C11.4714 7 11.7071 7 11.8536 7.14645C12 7.29289 12 7.5286 12 8V8.5C12 8.9714 12 9.20711 11.8536 9.35355C11.7071 9.5 11.4714 9.5 11 9.5H10.5C10.0286 9.5 9.79289 9.5 9.64645 9.35355C9.5 9.20711 9.5 8.9714 9.5 8.5V8Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M12 5.5C12 5.0286 12 4.79289 12.1464 4.64645C12.2929 4.5 12.5286 4.5 13 4.5H13.5C13.9714 4.5 14.2071 4.5 14.3536 4.64645C14.5 4.79289 14.5 5.0286 14.5 5.5V6C14.5 6.4714 14.5 6.70711 14.3536 6.85355C14.2071 7 13.9714 7 13.5 7H13C12.5286 7 12.2929 7 12.1464 6.85355C12 6.70711 12 6.4714 12 6V5.5Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M12 10.5C12 10.0286 12 9.79289 12.1464 9.64645C12.2929 9.5 12.5286 9.5 13 9.5H13.5C13.9714 9.5 14.2071 9.5 14.3536 9.64645C14.5 9.79289 14.5 10.0286 14.5 10.5V11C14.5 11.4714 14.5 11.7071 14.3536 11.8536C14.2071 12 13.9714 12 13.5 12H13C12.5286 12 12.2929 12 12.1464 11.8536C12 11.7071 12 11.4714 12 11V10.5Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-file-javs" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M7 14L6 15L7 16M11.5 16L12.5 17L11.5 18M10 14L8.5 18"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-jpeg" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M2 12C2 7.28595 2 4.92893 3.46447 3.46447C4.92893 2 7.28595 2 12 2C16.714 2 19.0711 2 20.5355 3.46447C22 4.92893 22 7.28595 22 12C22 16.714 22 19.0711 20.5355 20.5355C19.0711 22 16.714 22 12 22C7.28595 22 4.92893 22 3.46447 20.5355C2 19.0711 2 16.714 2 12Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <circle
                    cx="16"
                    cy="8"
                    r="2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M2 12.5001L3.75159 10.9675C4.66286 10.1702 6.03628 10.2159 6.89249 11.0721L11.1822 15.3618C11.8694 16.0491 12.9512 16.1428 13.7464 15.5839L14.0446 15.3744C15.1888 14.5702 16.7369 14.6634 17.7765 15.599L21 18.5001"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-file-mdb" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M5.11865 14.3686C5.11865 12.8105 5.11865 12.0315 5.60268 11.5475C6.0867 11.0635 6.86572 11.0635 8.42377 11.0635H10.0763C11.6344 11.0635 12.4134 11.0635 12.8974 11.5475C13.3815 12.0315 13.3815 12.8105 13.3815 14.3686V15.1949C13.3815 16.7529 13.3815 17.532 12.8974 18.016C12.4134 18.5 11.6344 18.5 10.0763 18.5H8.42377C6.86572 18.5 6.0867 18.5 5.60268 18.016C5.11865 17.532 5.11865 16.7529 5.11865 15.1949V14.3686Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M5.11865 14.3457H13.3813"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M8.48779 11.0635L8.48779 18.4999"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-mid" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M13 18V10V2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <circle
                    cx="9"
                    cy="18"
                    r="4"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M19 8C15.6863 8 13 5.31371 13 2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-file-mov" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M5.62305 14.8629C5.62305 13.6791 5.62305 13.0871 5.95001 12.6887C6.00986 12.6158 6.07674 12.5489 6.14967 12.4891C6.54808 12.1621 7.14 12.1621 8.32383 12.1621C9.50767 12.1621 10.0996 12.1621 10.498 12.4891C10.5709 12.5489 10.6378 12.6158 10.6977 12.6887C11.0246 13.0871 11.0246 13.6791 11.0246 14.8629V15.223C11.0246 16.4068 11.0246 16.9988 10.6977 17.3972C10.6378 17.4701 10.5709 17.537 10.498 17.5968C10.0996 17.9238 9.50767 17.9238 8.32383 17.9238C7.14 17.9238 6.54808 17.9238 6.14967 17.5968C6.07674 17.537 6.00986 17.4701 5.95001 17.3972C5.62305 16.9988 5.62305 16.4068 5.62305 15.223V14.8629Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M11.0254 14.1421L11.2625 14.0236C11.9632 13.6732 12.3136 13.498 12.5697 13.6563C12.8259 13.8147 12.8259 14.2064 12.8259 14.9898V15.0949C12.8259 15.8783 12.8259 16.2701 12.5697 16.4284C12.3136 16.5867 11.9632 16.4115 11.2625 16.0612L11.0254 15.9426V14.1421Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-mp3" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M13 18V10V2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <circle
                    cx="9"
                    cy="18"
                    r="4"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M19 8C15.6863 8 13 5.31371 13 2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-file-mp4" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M5.62305 14.8629C5.62305 13.6791 5.62305 13.0871 5.95001 12.6887C6.00986 12.6158 6.07674 12.5489 6.14967 12.4891C6.54808 12.1621 7.14 12.1621 8.32383 12.1621C9.50767 12.1621 10.0996 12.1621 10.498 12.4891C10.5709 12.5489 10.6378 12.6158 10.6977 12.6887C11.0246 13.0871 11.0246 13.6791 11.0246 14.8629V15.223C11.0246 16.4068 11.0246 16.9988 10.6977 17.3972C10.6378 17.4701 10.5709 17.537 10.498 17.5968C10.0996 17.9238 9.50767 17.9238 8.32383 17.9238C7.14 17.9238 6.54808 17.9238 6.14967 17.5968C6.07674 17.537 6.00986 17.4701 5.95001 17.3972C5.62305 16.9988 5.62305 16.4068 5.62305 15.223V14.8629Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M11.0254 14.1421L11.2625 14.0236C11.9632 13.6732 12.3136 13.498 12.5697 13.6563C12.8259 13.8147 12.8259 14.2064 12.8259 14.9898V15.0949C12.8259 15.8783 12.8259 16.2701 12.5697 16.4284C12.3136 16.5867 11.9632 16.4115 11.2625 16.0612L11.0254 15.9426V14.1421Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-mpeg" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M5.62305 14.8629C5.62305 13.6791 5.62305 13.0871 5.95001 12.6887C6.00986 12.6158 6.07674 12.5489 6.14967 12.4891C6.54808 12.1621 7.14 12.1621 8.32383 12.1621C9.50767 12.1621 10.0996 12.1621 10.498 12.4891C10.5709 12.5489 10.6378 12.6158 10.6977 12.6887C11.0246 13.0871 11.0246 13.6791 11.0246 14.8629V15.223C11.0246 16.4068 11.0246 16.9988 10.6977 17.3972C10.6378 17.4701 10.5709 17.537 10.498 17.5968C10.0996 17.9238 9.50767 17.9238 8.32383 17.9238C7.14 17.9238 6.54808 17.9238 6.14967 17.5968C6.07674 17.537 6.00986 17.4701 5.95001 17.3972C5.62305 16.9988 5.62305 16.4068 5.62305 15.223V14.8629Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M11.0254 14.1421L11.2625 14.0236C11.9632 13.6732 12.3136 13.498 12.5697 13.6563C12.8259 13.8147 12.8259 14.2064 12.8259 14.9898V15.0949C12.8259 15.8783 12.8259 16.2701 12.5697 16.4284C12.3136 16.5867 11.9632 16.4115 11.2625 16.0612L11.0254 15.9426V14.1421Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-pdf" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M6 14.5H14"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M6 18H11.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-png" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M2 12C2 7.28595 2 4.92893 3.46447 3.46447C4.92893 2 7.28595 2 12 2C16.714 2 19.0711 2 20.5355 3.46447C22 4.92893 22 7.28595 22 12C22 16.714 22 19.0711 20.5355 20.5355C19.0711 22 16.714 22 12 22C7.28595 22 4.92893 22 3.46447 20.5355C2 19.0711 2 16.714 2 12Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <circle
                    cx="16"
                    cy="8"
                    r="2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M2 12.5001L3.75159 10.9675C4.66286 10.1702 6.03628 10.2159 6.89249 11.0721L11.1822 15.3618C11.8694 16.0491 12.9512 16.1428 13.7464 15.5839L14.0446 15.3744C15.1888 14.5702 16.7369 14.6634 17.7765 15.599L21 18.5001"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-file-ppt" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M6 14.5H14"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M6 18H11.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-ps" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M8 10H6.5C5.67157 10 5 10.6716 5 11.5C5 12.3284 5.67157 13 6.5 13M8 10V13M8 10H9.5C10.3284 10 11 10.6716 11 11.5C11 12.3284 10.3284 13 9.5 13M8 13H6.5M8 13V16M8 13H9.5M6.5 13C5.67157 13 5 13.6716 5 14.5C5 15.3284 5.67157 16 6.5 16M8 16H6.5M8 16V17.5C8 18.3284 7.32843 19 6.5 19C5.67157 19 5 18.3284 5 17.5C5 16.6716 5.67157 16 6.5 16M9.5 13C8.67157 13 8 13.6716 8 14.5C8 15.3284 8.67157 16 9.5 16C10.3284 16 11 15.3284 11 14.5C11 13.6716 10.3284 13 9.5 13Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-psd" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M8 10H6.5C5.67157 10 5 10.6716 5 11.5C5 12.3284 5.67157 13 6.5 13M8 10V13M8 10H9.5C10.3284 10 11 10.6716 11 11.5C11 12.3284 10.3284 13 9.5 13M8 13H6.5M8 13V16M8 13H9.5M6.5 13C5.67157 13 5 13.6716 5 14.5C5 15.3284 5.67157 16 6.5 16M8 16H6.5M8 16V17.5C8 18.3284 7.32843 19 6.5 19C5.67157 19 5 18.3284 5 17.5C5 16.6716 5.67157 16 6.5 16M9.5 13C8.67157 13 8 13.6716 8 14.5C8 15.3284 8.67157 16 9.5 16C10.3284 16 11 15.3284 11 14.5C11 13.6716 10.3284 13 9.5 13Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-pub" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M6 14.5H14"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M6 18H11.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-rar" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M3 10C3 6.22876 3 4.34315 4.17157 3.17157C5.34315 2 7.22876 2 11 2H13C16.7712 2 18.6569 2 19.8284 3.17157C21 4.34315 21 6.22876 21 10V14C21 17.7712 21 19.6569 19.8284 20.8284C18.6569 22 16.7712 22 13 22H11C7.22876 22 5.34315 22 4.17157 20.8284C3 19.6569 3 17.7712 3 14V10Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M9.5 15.5V15.375C9.5 14.8918 9.89175 14.5 10.375 14.5H13.625C14.1082 14.5 14.5 14.8918 14.5 15.375V15.5C14.5 16.8807 13.3807 18 12 18C10.6193 18 9.5 16.8807 9.5 15.5Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M9.5 3C9.5 2.5286 9.5 2.29289 9.64645 2.14645C9.79289 2 10.0286 2 10.5 2H11C11.4714 2 11.7071 2 11.8536 2.14645C12 2.29289 12 2.5286 12 3V3.5C12 3.9714 12 4.20711 11.8536 4.35355C11.7071 4.5 11.4714 4.5 11 4.5H10.5C10.0286 4.5 9.79289 4.5 9.64645 4.35355C9.5 4.20711 9.5 3.9714 9.5 3.5V3Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M9.5 8C9.5 7.5286 9.5 7.29289 9.64645 7.14645C9.79289 7 10.0286 7 10.5 7H11C11.4714 7 11.7071 7 11.8536 7.14645C12 7.29289 12 7.5286 12 8V8.5C12 8.9714 12 9.20711 11.8536 9.35355C11.7071 9.5 11.4714 9.5 11 9.5H10.5C10.0286 9.5 9.79289 9.5 9.64645 9.35355C9.5 9.20711 9.5 8.9714 9.5 8.5V8Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M12 5.5C12 5.0286 12 4.79289 12.1464 4.64645C12.2929 4.5 12.5286 4.5 13 4.5H13.5C13.9714 4.5 14.2071 4.5 14.3536 4.64645C14.5 4.79289 14.5 5.0286 14.5 5.5V6C14.5 6.4714 14.5 6.70711 14.3536 6.85355C14.2071 7 13.9714 7 13.5 7H13C12.5286 7 12.2929 7 12.1464 6.85355C12 6.70711 12 6.4714 12 6V5.5Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M12 10.5C12 10.0286 12 9.79289 12.1464 9.64645C12.2929 9.5 12.5286 9.5 13 9.5H13.5C13.9714 9.5 14.2071 9.5 14.3536 9.64645C14.5 9.79289 14.5 10.0286 14.5 10.5V11C14.5 11.4714 14.5 11.7071 14.3536 11.8536C14.2071 12 13.9714 12 13.5 12H13C12.5286 12 12.2929 12 12.1464 11.8536C12 11.7071 12 11.4714 12 11V10.5Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-file-raw" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M2 12C2 7.28595 2 4.92893 3.46447 3.46447C4.92893 2 7.28595 2 12 2C16.714 2 19.0711 2 20.5355 3.46447C22 4.92893 22 7.28595 22 12C22 16.714 22 19.0711 20.5355 20.5355C19.0711 22 16.714 22 12 22C7.28595 22 4.92893 22 3.46447 20.5355C2 19.0711 2 16.714 2 12Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <circle
                    cx="16"
                    cy="8"
                    r="2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M2 12.5001L3.75159 10.9675C4.66286 10.1702 6.03628 10.2159 6.89249 11.0721L11.1822 15.3618C11.8694 16.0491 12.9512 16.1428 13.7464 15.5839L14.0446 15.3744C15.1888 14.5702 16.7369 14.6634 17.7765 15.599L21 18.5001"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-file-rss" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M7 14L6 15L7 16M11.5 16L12.5 17L11.5 18M10 14L8.5 18"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-svg" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M8 10H6.5C5.67157 10 5 10.6716 5 11.5C5 12.3284 5.67157 13 6.5 13M8 10V13M8 10H9.5C10.3284 10 11 10.6716 11 11.5C11 12.3284 10.3284 13 9.5 13M8 13H6.5M8 13V16M8 13H9.5M6.5 13C5.67157 13 5 13.6716 5 14.5C5 15.3284 5.67157 16 6.5 16M8 16H6.5M8 16V17.5C8 18.3284 7.32843 19 6.5 19C5.67157 19 5 18.3284 5 17.5C5 16.6716 5.67157 16 6.5 16M9.5 13C8.67157 13 8 13.6716 8 14.5C8 15.3284 8.67157 16 9.5 16C10.3284 16 11 15.3284 11 14.5C11 13.6716 10.3284 13 9.5 13Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-tiff" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M2 12C2 7.28595 2 4.92893 3.46447 3.46447C4.92893 2 7.28595 2 12 2C16.714 2 19.0711 2 20.5355 3.46447C22 4.92893 22 7.28595 22 12C22 16.714 22 19.0711 20.5355 20.5355C19.0711 22 16.714 22 12 22C7.28595 22 4.92893 22 3.46447 20.5355C2 19.0711 2 16.714 2 12Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <circle
                    cx="16"
                    cy="8"
                    r="2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M2 12.5001L3.75159 10.9675C4.66286 10.1702 6.03628 10.2159 6.89249 11.0721L11.1822 15.3618C11.8694 16.0491 12.9512 16.1428 13.7464 15.5839L14.0446 15.3744C15.1888 14.5702 16.7369 14.6634 17.7765 15.599L21 18.5001"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-file-txt" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M6 14.5H14"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M6 18H11.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-wav" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M13 18V10V2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <circle
                    cx="9"
                    cy="18"
                    r="4"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M19 8C15.6863 8 13 5.31371 13 2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-file-wma" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M13 18V10V2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <circle
                    cx="9"
                    cy="18"
                    r="4"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M19 8C15.6863 8 13 5.31371 13 2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-file-xml" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M7 14L6 15L7 16M11.5 16L12.5 17L11.5 18M10 14L8.5 18"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-xsl" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M7 14L6 15L7 16M11.5 16L12.5 17L11.5 18M10 14L8.5 18"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-file-zip" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M3 10C3 6.22876 3 4.34315 4.17157 3.17157C5.34315 2 7.22876 2 11 2H13C16.7712 2 18.6569 2 19.8284 3.17157C21 4.34315 21 6.22876 21 10V14C21 17.7712 21 19.6569 19.8284 20.8284C18.6569 22 16.7712 22 13 22H11C7.22876 22 5.34315 22 4.17157 20.8284C3 19.6569 3 17.7712 3 14V10Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M9.5 15.5V15.375C9.5 14.8918 9.89175 14.5 10.375 14.5H13.625C14.1082 14.5 14.5 14.8918 14.5 15.375V15.5C14.5 16.8807 13.3807 18 12 18C10.6193 18 9.5 16.8807 9.5 15.5Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M9.5 3C9.5 2.5286 9.5 2.29289 9.64645 2.14645C9.79289 2 10.0286 2 10.5 2H11C11.4714 2 11.7071 2 11.8536 2.14645C12 2.29289 12 2.5286 12 3V3.5C12 3.9714 12 4.20711 11.8536 4.35355C11.7071 4.5 11.4714 4.5 11 4.5H10.5C10.0286 4.5 9.79289 4.5 9.64645 4.35355C9.5 4.20711 9.5 3.9714 9.5 3.5V3Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M9.5 8C9.5 7.5286 9.5 7.29289 9.64645 7.14645C9.79289 7 10.0286 7 10.5 7H11C11.4714 7 11.7071 7 11.8536 7.14645C12 7.29289 12 7.5286 12 8V8.5C12 8.9714 12 9.20711 11.8536 9.35355C11.7071 9.5 11.4714 9.5 11 9.5H10.5C10.0286 9.5 9.79289 9.5 9.64645 9.35355C9.5 9.20711 9.5 8.9714 9.5 8.5V8Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M12 5.5C12 5.0286 12 4.79289 12.1464 4.64645C12.2929 4.5 12.5286 4.5 13 4.5H13.5C13.9714 4.5 14.2071 4.5 14.3536 4.64645C14.5 4.79289 14.5 5.0286 14.5 5.5V6C14.5 6.4714 14.5 6.70711 14.3536 6.85355C14.2071 7 13.9714 7 13.5 7H13C12.5286 7 12.2929 7 12.1464 6.85355C12 6.70711 12 6.4714 12 6V5.5Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M12 10.5C12 10.0286 12 9.79289 12.1464 9.64645C12.2929 9.5 12.5286 9.5 13 9.5H13.5C13.9714 9.5 14.2071 9.5 14.3536 9.64645C14.5 9.79289 14.5 10.0286 14.5 10.5V11C14.5 11.4714 14.5 11.7071 14.3536 11.8536C14.2071 12 13.9714 12 13.5 12H13C12.5286 12 12.2929 12 12.1464 11.8536C12 11.7071 12 11.4714 12 11V10.5Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-files" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M13 2.2627V5.0003C13 7.35732 13 8.53583 13.7322 9.26806C14.4645 10.0003 15.643 10.0003 18 10.0003H21.58"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3.17139 3.17157C4.34296 2 6.23851 2 10.0296 2C11.5546 2 12.3173 2.00011 13.0093 2.26562C13.7012 2.53114 14.2651 3.03857 15.3929 4.05365L19.3516 7.61621C20.6558 8.78998 21.3078 9.3774 21.6538 10.1543C21.9998 10.9312 22 11.8079 22 13.5625V14C22 17.7712 22 19.6566 20.8284 20.8281C19.6569 21.9997 17.7712 22 14 22L9.9969 21.9997C6.22761 21.9997 4.34284 21.9997 3.17157 20.8284C2 19.6569 2 17.7712 2 14V9.9982C2 6.22817 2 4.34296 3.17139 3.17157Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-filter" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M19 3H5C3.58579 3 2.87868 3 2.43934 3.4122C2 3.8244 2 4.48782 2 5.81466V6.50448C2 7.54232 2 8.06124 2.2596 8.49142C2.5192 8.9216 2.99347 9.18858 3.94202 9.72255L6.85504 11.3624C7.49146 11.7206 7.80967 11.8998 8.03751 12.0976C8.51199 12.5095 8.80408 12.9935 8.93644 13.5872C9 13.8722 9 14.2058 9 14.8729L9 17.5424C9 18.452 9 18.9067 9.25192 19.2613C9.50385 19.6158 9.95128 19.7907 10.8462 20.1406C12.7248 20.875 13.6641 21.2422 14.3321 20.8244C15 20.4066 15 19.4519 15 17.5424V14.8729C15 14.2058 15 13.8722 15.0636 13.5872C15.1959 12.9935 15.488 12.5095 15.9625 12.0976C16.1903 11.8998 16.5085 11.7206 17.145 11.3624L20.058 9.72255C21.0065 9.18858 21.4808 8.9216 21.7404 8.49142C22 8.06124 22 7.54232 22 6.50448V5.81466C22 4.48782 22 3.8244 21.5607 3.4122C21.1213 3 20.4142 3 19 3Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-filter-open" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M6.42018 10.2101C3.87294 10.9035 2 13.233 2 15.9999C2 19.3136 4.68629 21.9999 8 21.9999C11.3137 21.9999 14 19.3136 14 15.9999C14 15.2194 13.851 14.4738 13.5798 13.7898M11.9997 20.4722C13.0613 21.4223 14.4631 22 15.9998 22C19.3135 22 21.9998 19.3137 21.9998 16C21.9998 13.2331 20.1269 10.9036 17.5796 10.2102M17.9998 8C17.9998 11.3137 15.3135 14 11.9998 14C8.68609 14 5.9998 11.3137 5.9998 8C5.9998 4.68629 8.68609 2 11.9998 2C15.3135 2 17.9998 4.68629 17.9998 8Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-folder" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M18 10L13 10"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M2 6.94975C2 6.06722 2 5.62595 2.06935 5.25839C2.37464 3.64031 3.64031 2.37464 5.25839 2.06935C5.62595 2 6.06722 2 6.94975 2C7.33642 2 7.52976 2 7.71557 2.01738C8.51665 2.09229 9.27652 2.40704 9.89594 2.92051C10.0396 3.03961 10.1763 3.17633 10.4497 3.44975L11 4C11.8158 4.81578 12.2237 5.22367 12.7121 5.49543C12.9804 5.64471 13.2651 5.7626 13.5604 5.84678C14.0979 6 14.6747 6 15.8284 6H16.2021C18.8345 6 20.1506 6 21.0062 6.76946C21.0849 6.84024 21.1598 6.91514 21.2305 6.99383C22 7.84935 22 9.16554 22 11.7979V14C22 17.7712 22 19.6569 20.8284 20.8284C19.6569 22 17.7712 22 14 22H10C6.22876 22 4.34315 22 3.17157 20.8284C2 19.6569 2 17.7712 2 14V6.94975Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-frame-square" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M18.6169 2.40487C19.4062 2.62149 20.0251 2.95402 20.5355 3.46447C21.0457 3.97463 21.3781 4.59312 21.5948 5.38184M14.2227 2.00736C13.5461 2 12.8076 2 12 2C11.1924 2 10.4539 2 9.7773 2.00736M21.5952 18.6167C21.3786 19.406 21.0461 20.0249 20.5356 20.5354C20.0254 21.0455 19.407 21.378 18.6182 21.5946M21.9926 14.2228C22 13.5461 22 12.8077 22 12C22 11.1924 22 10.454 21.9926 9.77734M5.3833 21.5952C4.59397 21.3786 3.97509 21.0461 3.46464 20.5356C2.95447 20.0254 2.62203 19.407 2.4054 18.6182M9.77725 21.9926C10.4539 22 11.1923 22 12 22C12.8076 22 13.546 22 14.2227 21.9926M2.40478 5.3833C2.62141 4.59397 2.95394 3.97509 3.46438 3.46464C3.97455 2.95447 4.59304 2.62203 5.38176 2.4054M2.00736 9.77725C2 10.4539 2 11.1923 2 12C2 12.8076 2 13.546 2.00736 14.2227"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol
                id="icon-fullscreen-cursors-off"
                viewBox="0 0 24 24"
                fill="none"
                overflow="visible"
            >
                <path
                    d="M14 22C14 18.2288 14 16.3431 15.1716 15.1716C16.3431 14 18.2288 14 22 14"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M2 14C5.77124 14 7.65685 14 8.82843 15.1716C10 16.3431 10 18.2288 10 22"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M2 10C5.77124 10 7.65685 10 8.82843 8.82843C10 7.65685 10 5.77124 10 2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M22 10C18.2288 10 16.3431 10 15.1716 8.82843C14 7.65685 14 5.77124 14 2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol
                id="icon-fullscreen-cursors-on"
                viewBox="0 0 24 24"
                fill="none"
                overflow="visible"
            >
                <path
                    d="M22 14C22 17.7712 22 19.6569 20.8284 20.8284C19.6569 22 17.7712 22 14 22"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M10 22C6.22876 22 4.34315 22 3.17157 20.8284C2 19.6569 2 17.7712 2 14"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M10 2C6.22876 2 4.34315 2 3.17157 3.17157C2 4.34315 2 6.22876 2 10"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M14 2C17.7712 2 19.6569 2 20.8284 3.17157C22 4.34315 22 6.22876 22 10"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-fullscreen-frame" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M6 9.99739C6.01447 8.29083 6.10921 7.35004 6.72963 6.72963C7.35004 6.10921 8.29083 6.01447 9.99739 6"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M6 14.0007C6.01447 15.7072 6.10921 16.648 6.72963 17.2684C7.35004 17.8888 8.29083 17.9836 9.99739 17.998"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M17.9976 9.99739C17.9831 8.29083 17.8883 7.35004 17.2679 6.72963C16.6475 6.10921 15.7067 6.01447 14.0002 6"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M17.9976 14.0007C17.9831 15.7072 17.8883 16.648 17.2679 17.2684C16.6475 17.8888 15.7067 17.9836 14.0002 17.998"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M2 12C2 7.28595 2 4.92893 3.46447 3.46447C4.92893 2 7.28595 2 12 2C16.714 2 19.0711 2 20.5355 3.46447C22 4.92893 22 7.28595 22 12C22 16.714 22 19.0711 20.5355 20.5355C19.0711 22 16.714 22 12 22C7.28595 22 4.92893 22 3.46447 20.5355C2 19.0711 2 16.714 2 12Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-fullscreen-off" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M14 22C14 18.2288 14 16.3431 15.1716 15.1716C16.3431 14 18.2288 14 22 14"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M2 14C5.77124 14 7.65685 14 8.82843 15.1716C10 16.3431 10 18.2288 10 22"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M2 10C5.77124 10 7.65685 10 8.82843 8.82843C10 7.65685 10 5.77124 10 2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M22 10C18.2288 10 16.3431 10 15.1716 8.82843C14 7.65685 14 5.77124 14 2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-fullscreen-on" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M22 14C22 17.7712 22 19.6569 20.8284 20.8284C19.6569 22 17.7712 22 14 22"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M10 22C6.22876 22 4.34315 22 3.17157 20.8284C2 19.6569 2 17.7712 2 14"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M10 2C6.22876 2 4.34315 2 3.17157 3.17157C2 4.34315 2 6.22876 2 10"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M14 2C17.7712 2 19.6569 2 20.8284 3.17157C22 4.34315 22 6.22876 22 10"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol
                id="icon-fullscreen-on-cursors"
                viewBox="0 0 24 24"
                fill="none"
                overflow="visible"
            >
                <path
                    d="M22 14C22 17.7712 22 19.6569 20.8284 20.8284C19.6569 22 17.7712 22 14 22"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M10 22C6.22876 22 4.34315 22 3.17157 20.8284C2 19.6569 2 17.7712 2 14"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M10 2C6.22876 2 4.34315 2 3.17157 3.17157C2 4.34315 2 6.22876 2 10"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M14 2C17.7712 2 19.6569 2 20.8284 3.17157C22 4.34315 22 6.22876 22 10"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-grid" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M2 12C2 7.28595 2 4.92893 3.46447 3.46447C4.92893 2 7.28595 2 12 2C16.714 2 19.0711 2 20.5355 3.46447C22 4.92893 22 7.28595 22 12C22 16.714 22 19.0711 20.5355 20.5355C19.0711 22 16.714 22 12 22C7.28595 22 4.92893 22 3.46447 20.5355C2 19.0711 2 16.714 2 12Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M12 22L12 2.00003"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M2.00488 11.9951L22.0048 11.9951"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-group" viewBox="0 0 24 24" fill="none" overflow="visible">
                <circle
                    cx="12"
                    cy="6"
                    r="4"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M18 9C19.6569 9 21 7.88071 21 6.5C21 5.11929 19.6569 4 18 4"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M6 9C4.34315 9 3 7.88071 3 6.5C3 5.11929 4.34315 4 6 4"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <ellipse
                    cx="12"
                    cy="17"
                    rx="6"
                    ry="4"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M20 19C21.7542 18.6153 23 17.6411 23 16.5C23 15.3589 21.7542 14.3847 20 14"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M4 19C2.24575 18.6153 1 17.6411 1 16.5C1 15.3589 2.24575 14.3847 4 14"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-homework" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M3 8C3 5.17157 3 3.75736 3.87868 2.87868C4.75736 2 6.17157 2 9 2H15C17.8284 2 19.2426 2 20.1213 2.87868C21 3.75736 21 5.17157 21 8V16C21 18.8284 21 20.2426 20.1213 21.1213C19.2426 22 17.8284 22 15 22H9C6.17157 22 4.75736 22 3.87868 21.1213C3 20.2426 3 18.8284 3 16V8Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M8 2.5V22"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M2 12H4"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M2 16H4"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M2 8H4"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M11.5 6.5H16.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M11.5 10H16.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-list" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M20 7L4 7"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M15 12L4 12"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M9 17H4"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-lk" viewBox="0 0 24 24" fill="none" overflow="visible">
                <circle
                    cx="12"
                    cy="9"
                    r="3"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <circle
                    cx="12"
                    cy="12"
                    r="10"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M17.9691 20C17.81 17.1085 16.9247 15 11.9999 15C7.07521 15 6.18991 17.1085 6.03076 20"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-logout" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M12 20C7.58172 20 4 16.4183 4 12C4 7.58172 7.58172 4 12 4"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M10 12H20M17 15L20 12L17 9"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-menu-close" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M19.0068 5L5.00684 19"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M19 19L5 5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-menu-dots" viewBox="0 0 24 24" fill="none" overflow="visible">
                <circle
                    cx="5"
                    cy="12"
                    r="2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <circle
                    cx="12"
                    cy="12"
                    r="2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <circle
                    cx="19"
                    cy="12"
                    r="2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-minus" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M20 12L4 12"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-modal-frame" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M18.6169 2.40487C19.4062 2.62149 20.0251 2.95402 20.5355 3.46447C21.0457 3.97463 21.3781 4.59312 21.5948 5.38184M14.2227 2.00736C13.5461 2 12.8076 2 12 2C11.1924 2 10.4539 2 9.7773 2.00736M21.5952 18.6167C21.3786 19.406 21.0461 20.0249 20.5356 20.5354C20.0254 21.0455 19.407 21.378 18.6182 21.5946M21.9926 14.2228C22 13.5461 22 12.8077 22 12C22 11.1924 22 10.454 21.9926 9.77734M5.3833 21.5952C4.59397 21.3786 3.97509 21.0461 3.46464 20.5356C2.95447 20.0254 2.62203 19.407 2.4054 18.6182M9.77725 21.9926C10.4539 22 11.1923 22 12 22C12.8076 22 13.546 22 14.2227 21.9926M2.40478 5.3833C2.62141 4.59397 2.95394 3.97509 3.46438 3.46464C3.97455 2.95447 4.59304 2.62203 5.38176 2.4054M2.00736 9.77725C2 10.4539 2 11.1923 2 12C2 12.8076 2 13.546 2.00736 14.2227"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-module" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M4 8C4 5.17157 4 3.75736 4.87868 2.87868C5.75736 2 7.17157 2 10 2H14C16.8284 2 18.2426 2 19.1213 2.87868C20 3.75736 20 5.17157 20 8V16C20 18.8284 20 20.2426 19.1213 21.1213C18.2426 22 16.8284 22 14 22H10C7.17157 22 5.75736 22 4.87868 21.1213C4 20.2426 4 18.8284 4 16V8Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M19.8978 16H7.89778C6.96781 16 6.50282 16 6.12132 16.1022C5.08604 16.3796 4.2774 17.1883 4 18.2235"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M8 7H16"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M8 10.5H13"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-monitor" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M2 10C2 6.22876 2 4.34315 3.17157 3.17157C4.34315 2 6.22876 2 10 2H14C17.7712 2 19.6569 2 20.8284 3.17157C22 4.34315 22 6.22876 22 10V11C22 13.8284 22 15.2426 21.1213 16.1213C20.2426 17 18.8284 17 16 17H8C5.17157 17 3.75736 17 2.87868 16.1213C2 15.2426 2 13.8284 2 11V10Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M16 22H8"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M12 17L12 22"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M22 13H2"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-moon" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M12 22C17.5228 22 22 17.5228 22 12C22 11.5373 21.3065 11.4608 21.0672 11.8568C19.9289 13.7406 17.8615 15 15.5 15C11.9101 15 9 12.0899 9 8.5C9 6.13845 10.2594 4.07105 12.1432 2.93276C12.5392 2.69347 12.4627 2 12 2C6.47715 2 2 6.47715 2 12C2 17.5228 6.47715 22 12 22Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-note" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M20.3116 12.6473L20.8293 10.7154C21.4335 8.46034 21.7356 7.3328 21.5081 6.35703C21.3285 5.58657 20.9244 4.88668 20.347 4.34587C19.6157 3.66095 18.4881 3.35883 16.2331 2.75458C13.978 2.15033 12.8504 1.84821 11.8747 2.07573C11.1042 2.25537 10.4043 2.65945 9.86351 3.23687C9.27709 3.86298 8.97128 4.77957 8.51621 6.44561C8.43979 6.7254 8.35915 7.02633 8.27227 7.35057L8.27222 7.35077L7.75458 9.28263C7.15033 11.5377 6.84821 12.6652 7.07573 13.641C7.25537 14.4115 7.65945 15.1114 8.23687 15.6522C8.96815 16.3371 10.0957 16.6392 12.3508 17.2435L12.3508 17.2435C14.3834 17.7881 15.4999 18.0873 16.415 17.9744C16.5152 17.9621 16.6129 17.9448 16.7092 17.9223C17.4796 17.7427 18.1795 17.3386 18.7203 16.7612C19.4052 16.0299 19.7074 14.9024 20.3116 12.6473Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M16.415 17.9741C16.2065 18.6126 15.8399 19.1902 15.347 19.6519C14.6157 20.3368 13.4881 20.6389 11.2331 21.2432C8.97798 21.8474 7.85044 22.1495 6.87466 21.922C6.10421 21.7424 5.40432 21.3383 4.86351 20.7609C4.17859 20.0296 3.87647 18.9021 3.27222 16.647L2.75458 14.7151C2.15033 12.46 1.84821 11.3325 2.07573 10.3567C2.25537 9.58627 2.65945 8.88638 3.23687 8.34557C3.96815 7.66065 5.09569 7.35853 7.35077 6.75428C7.77741 6.63996 8.16368 6.53646 8.51621 6.44531"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M11.7769 10L16.6065 11.2941"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M11 12.8975L13.8978 13.6739"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-notification" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M22 10.5V12C22 16.714 22 19.0711 20.5355 20.5355C19.0711 22 16.714 22 12 22C7.28595 22 4.92893 22 3.46447 20.5355C2 19.0711 2 16.714 2 12C2 7.28595 2 4.92893 3.46447 3.46447C4.92893 2 7.28595 2 12 2H13.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <circle
                    cx="19"
                    cy="5"
                    r="3"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-paperclip" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M12.6885 11.3952L9.85786 14.2513C9.50256 14.6098 9.32491 14.7891 9.1954 14.9594C8.30108 16.1353 8.30108 17.7708 9.1954 18.9468C9.32491 19.1171 9.50256 19.2963 9.85786 19.6548C10.2132 20.0133 10.3908 20.1926 10.5596 20.3232C11.7251 21.2256 13.346 21.2256 14.5115 20.3232C14.6802 20.1926 14.8579 20.0133 15.2132 19.6548L18.8854 15.9496C20.3094 14.5128 21.0214 13.7944 21.4104 13.0241C22.1965 11.4673 22.1965 9.62483 21.4104 8.06802C21.0214 7.29773 20.3094 6.57934 18.8854 5.14257C17.4615 3.70579 16.7495 2.98741 15.9861 2.59492C14.4431 1.80169 12.6171 1.80169 11.0741 2.59492C10.3107 2.98741 9.59873 3.70579 8.17476 5.14257L4.44515 8.90572C3.64545 9.71261 3.2456 10.1161 2.97158 10.5128C1.67614 12.3882 1.67614 14.8794 2.97158 16.7548C3.2456 17.1515 3.64545 17.5549 4.44515 18.3618"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-pause" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M2 6C2 4.11438 2 3.17157 2.58579 2.58579C3.17157 2 4.11438 2 6 2C7.88562 2 8.82843 2 9.41421 2.58579C10 3.17157 10 4.11438 10 6V18C10 19.8856 10 20.8284 9.41421 21.4142C8.82843 22 7.88562 22 6 22C4.11438 22 3.17157 22 2.58579 21.4142C2 20.8284 2 19.8856 2 18V6Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M14 6C14 4.11438 14 3.17157 14.5858 2.58579C15.1716 2 16.1144 2 18 2C19.8856 2 20.8284 2 21.4142 2.58579C22 3.17157 22 4.11438 22 6V18C22 19.8856 22 20.8284 21.4142 21.4142C20.8284 22 19.8856 22 18 22C16.1144 22 15.1716 22 14.5858 21.4142C14 20.8284 14 19.8856 14 18V6Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-play" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M20.4086 9.35258C22.5305 10.5065 22.5305 13.4935 20.4086 14.6474L7.59662 21.6145C5.53435 22.736 3 21.2763 3 18.9671L3 5.0329C3 2.72368 5.53435 1.26402 7.59661 2.38548L20.4086 9.35258Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-plus" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M4 12L20 12"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M12.0204 4L12.0205 20.0003"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-refresh" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M3.67981 13L3.67981 11.3333C3.67981 6.73096 7.4402 3 12.0789 3C15.1178 3 17.7799 4.60136 19.2545 7M2 11.3333L3.67981 13L5.35962 11.3333"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <path
                    d="M20.3139 11V12.6667C20.3139 17.269 16.5391 21 11.8827 21C8.83213 21 6.15995 19.3986 4.67969 17M22.0001 12.6667L20.3139 11L18.6277 12.6667"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-reset-icon" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M18.364 8.04928L17.6569 7.34217C14.5327 4.21798 9.46734 4.21798 6.34315 7.34217C3.21895 10.4664 3.21895 15.5317 6.34315 18.6559C9.46734 21.7801 14.5327 21.7801 17.6569 18.6559C19.4737 16.8391 20.234 14.3658 19.9377 11.9995M18.364 3.80664V8.04928H14.1213"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-restorative" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M2 12C2 8.22876 2 6.34315 3.17157 5.17157C4.34315 4 6.22876 4 10 4H14C17.7712 4 19.6569 4 20.8284 5.17157C22 6.34315 22 8.22876 22 12V14C22 17.7712 22 19.6569 20.8284 20.8284C19.6569 22 17.7712 22 14 22H10C6.22876 22 4.34315 22 3.17157 20.8284C2 19.6569 2 17.7712 2 14V12Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M18 16L16 16M16 16L14 16M16 16L16 14M16 16L16 18"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M7 4V2.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M17 4V2.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M2.5 9H21.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-search" viewBox="0 0 24 24" fill="none" overflow="visible">
                <circle
                    cx="11.5"
                    cy="11.5"
                    r="9.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M18.5 18.5L22 22"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-search-close" viewBox="0 0 24 24" fill="none" overflow="visible">
                <circle
                    cx="11.5"
                    cy="11.5"
                    r="9.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M18.5 18.5L22 22"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M9 11.5H11.5H14"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-security" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M3 10.4167C3 7.21907 3 5.62028 3.37752 5.08241C3.75503 4.54454 5.25832 4.02996 8.26491 3.00079L8.83772 2.80472C10.405 2.26824 11.1886 2 12 2C12.8114 2 13.595 2.26824 15.1623 2.80472L15.7351 3.00079C18.7417 4.02996 20.245 4.54454 20.6225 5.08241C21 5.62028 21 7.21907 21 10.4167C21 10.8996 21 11.4234 21 11.9914C21 17.6294 16.761 20.3655 14.1014 21.5273C13.38 21.8424 13.0193 22 12 22C10.9807 22 10.62 21.8424 9.89856 21.5273C7.23896 20.3655 3 17.6294 3 11.9914C3 11.4234 3 10.8996 3 10.4167Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M9.5 12.4L10.9286 14L14.5 10"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-send" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M18.6357 15.6701L20.3521 10.5208C21.8516 6.02242 22.6013 3.77322 21.414 2.58595C20.2268 1.39869 17.9776 2.14842 13.4792 3.64788L8.32987 5.36432C4.69923 6.57453 2.88392 7.17964 2.36806 8.06698C1.87731 8.91112 1.87731 9.95369 2.36806 10.7978C2.88392 11.6852 4.69923 12.2903 8.32986 13.5005C8.91282 13.6948 9.2043 13.792 9.44793 13.9551C9.68404 14.1131 9.88687 14.316 10.0449 14.5521C10.208 14.7957 10.3052 15.0872 10.4995 15.6701C11.7097 19.3008 12.3148 21.1161 13.2022 21.6319C14.0463 22.1227 15.0889 22.1227 15.933 21.6319C16.8204 21.1161 17.4255 19.3008 18.6357 15.6701Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M10.1353 13.8027L15.6842 8.31497"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-settings" viewBox="0 0 24 24" fill="none" overflow="visible">
                <circle
                    cx="12"
                    cy="12"
                    r="3"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13.7654 2.15224C13.3978 2 12.9319 2 12 2C11.0681 2 10.6022 2 10.2346 2.15224C9.74457 2.35523 9.35522 2.74458 9.15223 3.23463C9.05957 3.45834 9.0233 3.7185 9.00911 4.09799C8.98826 4.65568 8.70226 5.17189 8.21894 5.45093C7.73564 5.72996 7.14559 5.71954 6.65219 5.45876C6.31645 5.2813 6.07301 5.18262 5.83294 5.15102C5.30704 5.08178 4.77518 5.22429 4.35436 5.5472C4.03874 5.78938 3.80577 6.1929 3.33983 6.99993C2.87389 7.80697 2.64092 8.21048 2.58899 8.60491C2.51976 9.1308 2.66227 9.66266 2.98518 10.0835C3.13256 10.2756 3.3397 10.437 3.66119 10.639C4.1338 10.936 4.43789 11.4419 4.43786 12C4.43783 12.5581 4.13375 13.0639 3.66118 13.3608C3.33965 13.5629 3.13248 13.7244 2.98508 13.9165C2.66217 14.3373 2.51966 14.8691 2.5889 15.395C2.64082 15.7894 2.87379 16.193 3.33973 17C3.80568 17.807 4.03865 18.2106 4.35426 18.4527C4.77508 18.7756 5.30694 18.9181 5.83284 18.8489C6.07289 18.8173 6.31632 18.7186 6.65204 18.5412C7.14547 18.2804 7.73556 18.27 8.2189 18.549C8.70224 18.8281 8.98826 19.3443 9.00911 19.9021C9.02331 20.2815 9.05957 20.5417 9.15223 20.7654C9.35522 21.2554 9.74457 21.6448 10.2346 21.8478C10.6022 22 11.0681 22 12 22C12.9319 22 13.3978 22 13.7654 21.8478C14.2554 21.6448 14.6448 21.2554 14.8477 20.7654C14.9404 20.5417 14.9767 20.2815 14.9909 19.902C15.0117 19.3443 15.2977 18.8281 15.781 18.549C16.2643 18.2699 16.8544 18.2804 17.3479 18.5412C17.6836 18.7186 17.927 18.8172 18.167 18.8488C18.6929 18.9181 19.2248 18.7756 19.6456 18.4527C19.9612 18.2105 20.1942 17.807 20.6601 16.9999C21.1261 16.1929 21.3591 15.7894 21.411 15.395C21.4802 14.8691 21.3377 14.3372 21.0148 13.9164C20.8674 13.7243 20.6602 13.5628 20.3387 13.3608C19.8662 13.0639 19.5621 12.558 19.5621 11.9999C19.5621 11.4418 19.8662 10.9361 20.3387 10.6392C20.6603 10.4371 20.8675 10.2757 21.0149 10.0835C21.3378 9.66273 21.4803 9.13087 21.4111 8.60497C21.3592 8.21055 21.1262 7.80703 20.6602 7C20.1943 6.19297 19.9613 5.78945 19.6457 5.54727C19.2249 5.22436 18.693 5.08185 18.1671 5.15109C17.9271 5.18269 17.6837 5.28136 17.3479 5.4588C16.8545 5.71959 16.2644 5.73002 15.7811 5.45096C15.2977 5.17191 15.0117 4.65566 14.9909 4.09794C14.9767 3.71848 14.9404 3.45833 14.8477 3.23463C14.6448 2.74458 14.2554 2.35523 13.7654 2.15224Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-smiley" viewBox="0 0 24 24" fill="none" overflow="visible">
                <circle
                    cx="12"
                    cy="12"
                    r="10"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M9 16C9.85038 16.6303 10.8846 17 12 17C13.1154 17 14.1496 16.6303 15 16"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M15.5 10.5C15.5 11.0523 15.2761 11.5 15 11.5C14.7239 11.5 14.5 11.0523 14.5 10.5C14.5 9.94772 14.7239 9.5 15 9.5C15.2761 9.5 15.5 9.94772 15.5 10.5Z"
                    stroke="currentColor"
                    stroke-linecap="round"
                />
                <ellipse
                    cx="9"
                    cy="10.5"
                    rx="0.5"
                    ry="1"
                    stroke="currentColor"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-square-checkbox" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M18.6169 2.40487C19.4062 2.62149 20.0251 2.95402 20.5355 3.46447C21.0457 3.97463 21.3781 4.59312 21.5948 5.38184M14.2227 2.00736C13.5461 2 12.8076 2 12 2C11.1924 2 10.4539 2 9.7773 2.00736M21.5952 18.6167C21.3786 19.406 21.0461 20.0249 20.5356 20.5354C20.0254 21.0455 19.407 21.378 18.6182 21.5946M21.9926 14.2228C22 13.5461 22 12.8077 22 12C22 11.1924 22 10.454 21.9926 9.77734M5.3833 21.5952C4.59397 21.3786 3.97509 21.0461 3.46464 20.5356C2.95447 20.0254 2.62203 19.407 2.4054 18.6182M9.77725 21.9926C10.4539 22 11.1923 22 12 22C12.8076 22 13.546 22 14.2227 21.9926M2.40478 5.3833C2.62141 4.59397 2.95394 3.97509 3.46438 3.46464C3.97455 2.95447 4.59304 2.62203 5.38176 2.4054M2.00736 9.77725C2 10.4539 2 11.1923 2 12C2 12.8076 2 13.546 2.00736 14.2227"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </symbol>
            <symbol id="icon-students" viewBox="0 0 24 24" fill="none" overflow="visible">
                <circle
                    cx="9"
                    cy="6"
                    r="4"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M15 9C16.6569 9 18 7.65685 18 6C18 4.34315 16.6569 3 15 3"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <ellipse
                    cx="9"
                    cy="17"
                    rx="7"
                    ry="4"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M18 14C19.7542 14.3847 21 15.3589 21 16.5C21 17.5293 19.9863 18.4229 18.5 18.8704"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-sun" viewBox="0 0 24 24" fill="none" overflow="visible">
                <circle
                    cx="12"
                    cy="12"
                    r="6"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M12 2V3"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M12 21V22"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M22 12L21 12"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M3 12L2 12"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M19.0708 4.92969L18.678 5.32252"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M5.32178 18.6777L4.92894 19.0706"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M19.0708 19.0703L18.678 18.6775"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M5.32178 5.32227L4.92894 4.92943"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-task" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M16 4.00195C18.175 4.01406 19.3529 4.11051 20.1213 4.87889C21 5.75757 21 7.17179 21 10.0002V16.0002C21 18.8286 21 20.2429 20.1213 21.1215C19.2426 22.0002 17.8284 22.0002 15 22.0002H9C6.17157 22.0002 4.75736 22.0002 3.87868 21.1215C3 20.2429 3 18.8286 3 16.0002V10.0002C3 7.17179 3 5.75757 3.87868 4.87889C4.64706 4.11051 5.82497 4.01406 8 4.00195"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M10.5 14L17 14"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M7 14H7.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M7 10.5H7.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M7 17.5H7.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M10.5 10.5H17"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M10.5 17.5H17"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M8 3.5C8 2.67157 8.67157 2 9.5 2H14.5C15.3284 2 16 2.67157 16 3.5V4.5C16 5.32843 15.3284 6 14.5 6H9.5C8.67157 6 8 5.32843 8 4.5V3.5Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-theme-red" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M2 6C2 4.59987 2 3.8998 2.27248 3.36502C2.51217 2.89462 2.89462 2.51217 3.36502 2.27248C3.8998 2 4.59987 2 6 2C7.40013 2 8.1002 2 8.63498 2.27248C9.10538 2.51217 9.48783 2.89462 9.72752 3.36502C10 3.8998 10 4.59987 10 6V18C10 19.4001 10 20.1002 9.72752 20.635C9.48783 21.1054 9.10538 21.4878 8.63498 21.7275C8.1002 22 7.40013 22 6 22C4.59987 22 3.8998 22 3.36502 21.7275C2.89462 21.4878 2.51217 21.1054 2.27248 20.635C2 20.1002 2 19.4001 2 18V6Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M7 19H5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M13.3137 4.929L11.1716 7.07109C10.5935 7.64915 10.3045 7.93818 10.1522 8.30573C10 8.67327 10 9.08202 10 9.89952L10 19.5564L18.9705 10.5859C19.9606 9.59581 20.4556 9.10079 20.6411 8.52997C20.8042 8.02786 20.8042 7.48699 20.6411 6.98489C20.4556 6.41406 19.9606 5.91904 18.9705 4.929C17.9805 3.93896 17.4855 3.44394 16.9146 3.25847C16.4125 3.09532 15.8717 3.09532 15.3695 3.25847C14.7987 3.44394 14.3037 3.93896 13.3137 4.929Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M6 22L18 22C19.4001 22 20.1002 22 20.635 21.7275C21.1054 21.4878 21.4878 21.1054 21.7275 20.635C22 20.1002 22 19.4001 22 18C22 16.5999 22 15.8998 21.7275 15.365C21.4878 14.8946 21.1054 14.5122 20.635 14.2725C20.1002 14 19.4001 14 18 14L15.5 14"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-trash" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M20.5001 6H3.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M18.8332 8.5L18.3732 15.3991C18.1962 18.054 18.1077 19.3815 17.2427 20.1907C16.3777 21 15.0473 21 12.3865 21H11.6132C8.95235 21 7.62195 21 6.75694 20.1907C5.89194 19.3815 5.80344 18.054 5.62644 15.3991L5.1665 8.5"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M9.5 11L10 16"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M14.5 11L14 16"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M6.5 6C6.55588 6 6.58382 6 6.60915 5.99936C7.43259 5.97849 8.15902 5.45491 8.43922 4.68032C8.44784 4.65649 8.45667 4.62999 8.47434 4.57697L8.57143 4.28571C8.65431 4.03708 8.69575 3.91276 8.75071 3.8072C8.97001 3.38607 9.37574 3.09364 9.84461 3.01877C9.96213 3 10.0932 3 10.3553 3H13.6447C13.9068 3 14.0379 3 14.1554 3.01877C14.6243 3.09364 15.03 3.38607 15.2493 3.8072C15.3043 3.91276 15.3457 4.03708 15.4286 4.28571L15.5257 4.57697C15.5433 4.62992 15.5522 4.65651 15.5608 4.68032C15.841 5.45491 16.5674 5.97849 17.3909 5.99936C17.4162 6 17.4441 6 17.5 6"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-user-add" viewBox="0 0 24 24" fill="none" overflow="visible">
                <circle
                    cx="12"
                    cy="6"
                    r="4"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M18 14.6667V17.3333"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <path
                    d="M16.6665 16L19.3332 16"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <path
                    d="M22 16C22 18.2091 20.2091 20 18 20C15.7909 20 14 18.2091 14 16C14 13.7909 15.7909 12 18 12C20.2091 12 22 13.7909 22 16Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M15.02 13.3317C14.0882 13.1178 13.0685 13 12 13C7.58172 13 4 15.0147 4 17.5C4 19.9853 4 22 12 22C17.5794 22 19.2676 21.02 19.7784 19.5839"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-user-check" viewBox="0 0 24 24" fill="none" overflow="visible">
                <circle
                    cx="12"
                    cy="6"
                    r="4"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M16.6665 16L17.5 17L19.3332 15.1111"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <path
                    d="M22 16C22 18.2091 20.2091 20 18 20C15.7909 20 14 18.2091 14 16C14 13.7909 15.7909 12 18 12C20.2091 12 22 13.7909 22 16Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M15.02 13.3317C14.0882 13.1178 13.0685 13 12 13C7.58172 13 4 15.0147 4 17.5C4 19.9853 4 22 12 22C17.5794 22 19.2676 21.02 19.7784 19.5839"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-volume-high" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M1.53479 10.9714C1.60847 9.76255 1.64531 9.15814 1.95854 8.57679C2.24473 8.04563 2.7923 7.53042 3.33988 7.27707C3.93921 6.99979 4.62617 6.99979 6.00008 6.99979C6.51215 6.99979 6.76819 6.99979 7.0162 6.95791C7.26138 6.9165 7.50046 6.84478 7.72795 6.74438C7.95806 6.64283 8.17181 6.50189 8.59932 6.22002L8.81825 6.07566C11.3612 4.39898 12.6327 3.56063 13.7001 3.92487C13.9047 3.9947 14.1028 4.09551 14.2797 4.21984C15.2024 4.86829 15.2725 6.37699 15.4127 9.3944C15.4646 10.5117 15.5 11.4679 15.5 11.9998C15.5 12.5317 15.4646 13.4879 15.4127 14.6052C15.2725 17.6226 15.2024 19.1313 14.2797 19.7797C14.1028 19.9041 13.9047 20.0049 13.7001 20.0747C12.6327 20.4389 11.3612 19.6006 8.81825 17.9239L8.59932 17.7796C8.17181 17.4977 7.95806 17.3567 7.72795 17.2552C7.50046 17.1548 7.26138 17.0831 7.0162 17.0417C6.76819 16.9998 6.51215 16.9998 6.00008 16.9998C4.62617 16.9998 3.93921 16.9998 3.33988 16.7225C2.7923 16.4692 2.24473 15.9539 1.95854 15.4228C1.64531 14.8414 1.60847 14.237 1.53479 13.0282C1.51299 12.6706 1.5 12.3222 1.5 11.9998C1.5 11.6774 1.51299 11.329 1.53479 10.9714Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M20 6C20 6 21.5 7.8 21.5 12C21.5 16.2 20 18 20 18"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M18 9C18 9 18.5 9.9 18.5 12C18.5 14.1 18 15 18 15"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-volume-low" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M1.53479 10.9714C1.60847 9.76255 1.64531 9.15814 1.95854 8.57679C2.24473 8.04563 2.7923 7.53042 3.33988 7.27707C3.93921 6.99979 4.62617 6.99979 6.00008 6.99979C6.51215 6.99979 6.76819 6.99979 7.0162 6.95791C7.26138 6.9165 7.50046 6.84478 7.72795 6.74438C7.95806 6.64283 8.17181 6.50189 8.59932 6.22002L8.81825 6.07566C11.3612 4.39898 12.6327 3.56063 13.7001 3.92487C13.9047 3.9947 14.1028 4.09551 14.2797 4.21984C15.2024 4.86829 15.2725 6.37699 15.4127 9.3944C15.4646 10.5117 15.5 11.4679 15.5 11.9998C15.5 12.5317 15.4646 13.4879 15.4127 14.6052C15.2725 17.6226 15.2024 19.1313 14.2797 19.7797C14.1028 19.9041 13.9047 20.0049 13.7001 20.0747C12.6327 20.4389 11.3612 19.6006 8.81825 17.9239L8.59932 17.7796C8.17181 17.4977 7.95806 17.3567 7.72795 17.2552C7.50046 17.1548 7.26138 17.0831 7.0162 17.0417C6.76819 16.9998 6.51215 16.9998 6.00008 16.9998C4.62617 16.9998 3.93921 16.9998 3.33988 16.7225C2.7923 16.4692 2.24473 15.9539 1.95854 15.4228C1.64531 14.8414 1.60847 14.237 1.53479 13.0282C1.51299 12.6706 1.5 12.3222 1.5 11.9998C1.5 11.6774 1.51299 11.329 1.53479 10.9714Z"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M18 9C18 9 18.5 9.9 18.5 12C18.5 14.1 18 15 18 15"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-volume-mute" viewBox="0 0 24 24" fill="none" overflow="visible">
                <path
                    d="M15.5 11.9998C15.5 12.5317 15.4646 13.4879 15.4127 14.6052C15.2725 17.6226 15.2024 19.1313 14.2797 19.7797C14.1028 19.9041 13.9047 20.0049 13.7001 20.0747C12.7327 20.4048 11.5975 19.747 9.5 18.3725M7.0162 17.0417C6.76819 16.9998 6.51215 16.9998 6.00008 16.9998C4.62617 16.9998 3.93921 16.9998 3.33988 16.7225C2.7923 16.4692 2.24473 15.9539 1.95854 15.4228C1.64531 14.8414 1.60847 14.237 1.53479 13.0282C1.51299 12.6706 1.5 12.3222 1.5 11.9998C1.5 11.6774 1.51299 11.329 1.53479 10.9714C1.60847 9.76255 1.64531 9.15814 1.95854 8.57679C2.24473 8.04563 2.7923 7.53042 3.33988 7.27707C3.93921 6.99979 4.62617 6.99979 6.00008 6.99979C6.51215 6.99979 6.76819 6.99979 7.0162 6.95791C7.26138 6.9165 7.50046 6.84478 7.72795 6.74438C7.95806 6.64283 8.17181 6.50189 8.59932 6.22002L8.81825 6.07566C11.3612 4.39898 12.6327 3.56063 13.7001 3.92487C13.9047 3.9947 14.1028 4.09551 14.2797 4.21984C15.115 4.80685 15.2516 6.09882 15.374 8.57679"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M20 18C20 18 21.5 16.2 21.5 12C21.5 9.56658 20.9965 7.93882 20.5729 7"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M18 15C18 15 18.5 14.1 18.5 12C18.5 11.1381 18.4158 10.4784 18.3165 10"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
                <path
                    d="M22 2L2 22"
                    stroke="currentColor"
                    stroke-width="inherit"
                    stroke-linecap="round"
                />
            </symbol>
            <symbol id="icon-close-frame" viewBox="0 0 36 36" fill="none" overflow="visible">
                <g transform="translate(18 18) scale(1.12) translate(-18 -18)">
                    <path
                        d="M3 19.44V22.5C3 30 6 33 13.5 33H22.5C30 33 33 30 33 22.5V13.5C33 6 30 3 22.5 3H13.5C6 3 3 6 3 13.5"
                        stroke="currentColor"
                        stroke-width="inherit"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        pathLength="1"
                    />
                </g>
            </symbol>
            <symbol id="icon-corner-mobile-down" viewBox="0 0 73 27">
                <path
                    fill-rule="evenodd"
                    clip-rule="evenodd"
                    d="M3.8147e-06 27L46 27L46 -3.8147e-06L44 -3.63985e-06L44 3C44 15.1503 34.1503 25 22 25C9.8541 25 0.00707904 15.1573 1.7177e-06 3.0131L3.8147e-06 27Z"
                    fill="currentColor"
                />
                <path
                    fill-rule="evenodd"
                    clip-rule="evenodd"
                    d="M48 27L73 27L73 24.9777C72.6685 24.9925 72.3351 25 72 25C59.8497 25 50 15.1503 50 3L50 1.03375e-07L48 2.7822e-07L48 27Z"
                    fill="currentColor"
                />
            </symbol>
            <symbol id="icon-corner-mobile-up" viewBox="0 0 96 96">
                <path
                    fill-rule="evenodd"
                    clip-rule="evenodd"
                    d="M74 50H50V74H52.0821C53.044 62.3404 62.3404 53.044 74 52.0821V50Z"
                    fill="currentColor"
                />
                <path
                    fill-rule="evenodd"
                    clip-rule="evenodd"
                    d="M48 50H0V96H2V74C2 61.8497 11.8497 52 24 52C36.1503 52 46 61.8497 46 74V96H48V50Z"
                    fill="currentColor"
                />
                <path
                    fill-rule="evenodd"
                    clip-rule="evenodd"
                    d="M50 0L50 48L96 48L96 46L74 46C61.8497 46 52 36.1503 52 24C52 11.8497 61.8497 2 74 2L96 2L96 5.48545e-07L50 0Z"
                    fill="currentColor"
                />
            </symbol>
            <symbol id="icon-corner-mobile-up-right" viewBox="0 0 32 90">
                <path d="M0 50H6C19.2548 50 30 60.7452 30 74V90H32V48H0V50Z" fill="currentColor" />
                <path
                    d="M-5.48545e-07 3.81596e-07L-5.1277e-07 3L8 3C19.0457 3 28 11.9543 28 23C28 34.0457 19.0457 43 8 43L-3.57749e-08 43L0 46L32 46L32 0L-5.48545e-07 3.81596e-07Z"
                    fill="currentColor"
                />
            </symbol>
            <symbol id="icon-corner-pc-down" viewBox="0 0 182 42">
                <path
                    fill-rule="evenodd"
                    clip-rule="evenodd"
                    d="M138 42H0V0H2V10C2 26.5685 15.4315 40 32 40H106C122.569 40 136 26.5685 136 10V0H138V42Z"
                    fill="currentColor"
                />
                <path
                    fill-rule="evenodd"
                    clip-rule="evenodd"
                    d="M182 42H140V0H142V10C142 26.5685 155.431 40 172 40H182V42Z"
                    fill="currentColor"
                />
            </symbol>
            <symbol id="icon-corner-pc-up" viewBox="0 0 170 130">
                <path
                    fill-rule="evenodd"
                    clip-rule="evenodd"
                    d="M136 88H0V120C0 103.431 13.4315 90 30 90H104C120.569 90 134 103.431 134 120V130H136V88Z"
                    fill="currentColor"
                />
                <path
                    fill-rule="evenodd"
                    clip-rule="evenodd"
                    d="M170 88H138V130H140V120C140 103.431 153.431 90 170 90V88Z"
                    fill="currentColor"
                />
                <path
                    fill-rule="evenodd"
                    clip-rule="evenodd"
                    d="M170 0H138V43H140V32C140 15.4315 153.431 2 170 2V0Z"
                    fill="currentColor"
                />
                <path
                    fill-rule="evenodd"
                    clip-rule="evenodd"
                    d="M138 43L138 86L170 86L170 84C153.431 84 140 70.5685 140 54L140 43L138 43Z"
                    fill="currentColor"
                />
            </symbol>
            <symbol id="icon-corner-pc-up-right" viewBox="0 0 32 130">
                <path
                    fill-rule="evenodd"
                    clip-rule="evenodd"
                    d="M0 88H32V130H30V120C30 103.431 16.5685 90 0 90V88Z"
                    fill="currentColor"
                />
                <path
                    fill-rule="evenodd"
                    clip-rule="evenodd"
                    d="M0 0H32V42H30V32C30 15.4315 16.5685 2 0 2V0Z"
                    fill="currentColor"
                />
                <path
                    fill-rule="evenodd"
                    clip-rule="evenodd"
                    d="M32 42L32 86L-3.8147e-06 86L8.74228e-08 84C16.5685 84 30 70.5685 30 54L30 42L32 42Z"
                    fill="currentColor"
                />
            </symbol>
        </defs>
    </svg>
</template>

<script setup></script>
<style scoped>
.app-icon-sprite {
    position: absolute;
    width: 0;
    height: 0;
    overflow: hidden;
}
</style>
